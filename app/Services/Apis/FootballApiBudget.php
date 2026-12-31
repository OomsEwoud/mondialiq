<?php

namespace App\Services\Apis;

use App\Services\Football\DataSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FootballApiBudget
{
    public function key(): string
    {
        return 'football:budget:'.hash('sha256', (string) config('services.api_football.api_key'));
    }

    public function available(ApiPriority $priority = ApiPriority::Critical): bool
    {
        return $this->canExecute($priority);
    }

    private function state(bool $write = false): array
    {
        $now = now('UTC');
        $key = hash('sha256', $this->key());
        $blank = ['account' => $key, 'day' => $now->toDateString(), 'used' => 0, 'remaining' => null, 'daily_limit' => null, 'blocked_until' => 0, 'window' => $now->timestamp, 'minute_used' => 0, 'minute_left' => null, 'minute_limit' => null, 'observed' => null];
        $q = DB::table('football_budgets')->where('account', $key);
        if ($write) {
            if (! (clone $q)->exists()) {
                DB::table('football_budgets')->insertOrIgnore($blank);
            }
            $q->lockForUpdate();
        }
        $r = (array) $q->first() ?: $blank;
        if ($r['day'] !== $blank['day']) {
            $r = array_replace($r, array_intersect_key($blank, array_flip(['day', 'used', 'remaining', 'daily_limit', 'observed'])));
        }
        if ($now->timestamp >= $r['window'] + 60) {
            $r = array_replace($r, ['window' => $now->timestamp, 'minute_used' => 0, 'minute_left' => null]);
        }

        return $r;
    }

    public function quota(): ?ApiQuota
    {
        $r = $this->state();

        return ! $r['observed'] ? null : new ApiQuota($r['daily_limit'], $r['remaining'], $r['minute_limit'], $r['minute_left'], CarbonImmutable::createFromTimestampUTC($r['observed']));
    }

    public function summary(): array
    {
        return $this->calculate($this->state());
    }

    private function calculate(array $r): array
    {
        $this->validateThresholds();
        $d = DataSettings::get();
        $profile = (int) ($d['limit'] ?? config('api-football.quota.profile'));
        if (! in_array($profile, [100, 7500, 75000, 150000], true)) {
            throw new InvalidArgumentException('Invalid daily profile.');
        }
        $limit = min($profile, $r['daily_limit'] ?: $profile);
        $minute = min((int) ($d['minute'] ?? config('football_sync.max_requests_per_minute', 60)), $r['minute_limit'] ?: PHP_INT_MAX);
        $left = max(0, min($limit - $r['used'], $r['remaining'] ?? PHP_INT_MAX));
        $minuteLeft = max(0, min($minute - $r['minute_used'], $r['minute_left'] ?? PHP_INT_MAX));
        $reserve = min((int) config('api-football.quota.reserve'), (int) ceil($limit * .10));
        $stop = max($reserve, (int) ceil($limit * max((int) ($d['stop'] ?? 25), (int) config('api-football.quota.warning_percent')) / 100));
        $percentage = min(100 * $left / $limit, 100 * ($r['remaining'] ?? $limit) / max(1, $r['daily_limit'] ?: $limit));
        $status = match (true) {
            $left === 0 => 'EXHAUSTED',
            $r['remaining'] === null => 'UNKNOWN',
            $left <= $reserve => 'RESERVE',
            $percentage <= config('api-football.quota.critical_percent') => 'CRITICAL',
            $percentage <= config('api-football.quota.warning_percent') => 'WARNING',
            default => 'HEALTHY'
        };

        return compact('status', 'limit', 'left', 'minute', 'minuteLeft', 'reserve', 'stop') + ['used' => $r['used'], 'blocked' => $r['blocked_until'], 'observed' => $r['observed']];
    }

    public function status(): string
    {
        return $this->summary()['status'];
    }

    public function effectiveRemaining(): ?int
    {
        $v = $this->summary();

        return $v['status'] === 'UNKNOWN' ? null : $v['left'];
    }

    public function canExecute(ApiPriority $priority): bool
    {
        return $this->allows($this->summary(), $priority);
    }

    private function allows(array $s, ApiPriority $p): bool
    {
        if (Cache::has($this->key().':paused') || $s['blocked'] > now()->timestamp || $s['minuteLeft'] <= ($p === ApiPriority::Critical ? 0 : min((int) config('api-football.quota.minute_reserve'), (int) floor($s['minute'] / 10)))) {
            return false;
        }
        if ($p === ApiPriority::Background && $s['left'] <= $s['stop']) {
            return false;
        }

        return match ($s['status']) {
            'EXHAUSTED' => false,'RESERVE' => $p === ApiPriority::Critical,'CRITICAL' => $p->value <= 1,'WARNING' => $p->value <= 2,
            'UNKNOWN' => $s['used'] < min((int) config('api-football.quota.unknown_cap'), $s['limit'] - $s['reserve']),
            default => true
        };
    }

    public function reserve(ApiPriority $priority, bool $attempted): void
    {
        DB::transaction(function () use ($priority, $attempted) {
            $r = $this->state(true);
            if (! $this->allows($this->calculate($r), $priority)) {
                throw new FootballApiBudgetExceeded($attempted);
            }
            $r['used']++;
            $r['minute_used']++;
            foreach (['remaining', 'minute_left'] as $name) {
                if ($r[$name] !== null) {
                    $r[$name]--;
                }
            }
            DB::table('football_budgets')->where('account', $r['account'])->update($r);
        }, 3);
    }

    public function observe(Response $response, ?int $sentAt = null): void
    {
        $q = ApiQuota::fromResponse($response);
        DB::transaction(function () use ($q, $response, $sentAt) {
            $r = $this->state(true);
            $now = now('UTC');
            if ($sentAt !== null && $sentAt < $now->startOfDay()->timestamp) {
                return;
            }
            foreach (['daily_limit' => $q->dailyLimit, 'remaining' => $q->dailyRemaining, 'minute_limit' => $q->minuteLimit, 'minute_left' => $q->minuteRemaining] as $name => $value) {
                if ($value === null || $value > 10000000 || ($name === 'minute_left' && $sentAt !== null && $sentAt < $r['window'])) {
                    continue;
                }
                $r[$name] = min($value, $r[$name] ?? $value);
                $r['observed'] = $q->lastUpdatedAt->timestamp;
            }
            if ($response->status() === 429 || $q->minuteRemaining === 0 || $response->json('errors.rateLimit') || ($response->serverError() && $response->header('Retry-After'))) {
                $h = $response->header('Retry-After') ?? '';
                $seconds = ctype_digit($h) ? (int) $h : (strtotime($h) ?: time()) - time();
                $r['blocked_until'] = max($r['blocked_until'], now()->timestamp + max(60, min(86400, $seconds)));
            }
            DB::table('football_budgets')->where('account', $r['account'])->update($r);
        }, 3);
    }

    public function recordUsage(string $endpoint, string $caller): void
    {
        $key = $this->key().':usage:'.now('UTC')->toDateString();
        Cache::lock($key.':lock', 10)->block(5, function () use ($key, $endpoint, $caller): void {
            $usage = Cache::get($key, []);
            $usage[$endpoint][$caller] = ($usage[$endpoint][$caller] ?? 0) + 1;
            Cache::put($key, $usage, now('UTC')->addDays(2));
        });
    }

    public function usage(): array
    {
        $usage = Cache::get($this->key().':usage:'.now('UTC')->toDateString(), []);
        foreach (DB::table('football_requests')->where('attempt', '>', 0)->where('created_at', '>=', now('UTC')->startOfDay())->groupBy('endpoint', 'caller')->selectRaw('endpoint,caller,count(*) as calls')->get() as $row) {
            $usage[$row->endpoint][$row->caller] = max($row->calls, $usage[$row->endpoint][$row->caller] ?? 0);
        }

        return $usage;
    }

    private function validateThresholds(): void
    {
        $warning = config('api-football.quota.warning_percent', 25);
        $critical = config('api-football.quota.critical_percent', 10);
        if (! is_numeric($warning) || ! is_numeric($critical) || $critical < 0 || $warning <= $critical || $warning > 100
            || ! is_numeric(config('api-football.quota.reserve', 500)) || ! is_numeric(config('api-football.quota.minute_reserve', 2))
            || config('api-football.quota.reserve', 500) < 0 || config('api-football.quota.minute_reserve', 2) < 0) {
            throw new InvalidArgumentException('API Football quota-config ongeldig: 0 <= critical < warning <= 100; reserves moeten positief of nul zijn.');
        }
    }
}
