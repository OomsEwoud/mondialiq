<?php

namespace App\Services\Apis;

use App\Concerns\FootballApi\FixtureEndpoints;
use App\Concerns\FootballApi\MetadataEndpoints;
use App\Concerns\FootballApi\OddsEndpoint;
use App\Concerns\FootballApi\TeamEndpoints;
use App\Models\Fixture;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;

class FootballApiService
{
    use FixtureEndpoints, MetadataEndpoints, OddsEndpoint, TeamEndpoints;

    private const string API_KEY_HEADER = 'x-apisports-key';

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int REQUEST_TIMEOUT_SECONDS = 20;

    private int $pageCount = 1;

    public function pages(): int
    {
        return $this->pageCount;
    }

    private ?string $fetchedAt = null;

    public function fetchedAt(): ?string
    {
        return $this->fetchedAt;
    }

    private string $baseUrl;

    private string $apiKey;

    private function configure(): void
    {
        $this->baseUrl = $this->configString('services.api_football.base_url');
        $this->apiKey = $this->configString('services.api_football.api_key');
    }

    private function rawCall(string $endpoint, array $params = []): array
    {
        // Artisan also resolves import commands for quota-free status and dry runs.
        $this->configure();
        $cacheParams = $params;
        ksort($cacheParams);
        $key = 'football:response:v2:'.hash('sha256', $this->baseUrl.$this->apiKey.$endpoint.json_encode($cacheParams));
        if ($endpoint === '/predictions' && isset($params['fixture'])) {
            $game = Fixture::where('external_id', $params['fixture'])->first();
            if ($game) {
                $key .= ':'.hash('sha256', (CarbonImmutable::parse($game->kickoffAt())->lte(now()->addHours(24)->addMinutes(15)) ? 'near' : 'far'));
            }
        }
        $ttl = (int) (config('football_sync.reference_ttl')[$endpoint] ?? 10);

        return Cache::lock($key.':lock', 90)->block(5, function () use ($key, $ttl, $endpoint, $params) {
            $entry = Cache::get($key);
            if ($entry !== null) {
                $this->recordRequest($endpoint, 0, null, hrtime(true), $params, count($entry['json']['response']));
            } else {
                $entry = ['json' => $this->request($endpoint, $params), 'at' => now('UTC')->toIso8601String()];
                Cache::put($key, $entry, $ttl);
            }
            $this->fetchedAt = $entry['at'];

            return $entry['json'];
        });
    }

    private function request(string $endpoint, array $params): array
    {
        $budget = app(FootballApiBudget::class);
        $priority = app(FootballApiContext::class)->priority($endpoint, $params);

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $budget->reserve($priority, $attempt > 1);
            $started = hrtime(true);
            $sentAt = now()->timestamp;

            try {
                $response = $this->httpClient()->get($this->url($endpoint), $params);
            } catch (ConnectionException) {
                $this->recordRequest($endpoint, $attempt, null, $started, $params);
                if ($attempt === 2) {
                    throw new RuntimeException("API call to {$endpoint} failed: connection error.");
                }
                Sleep::for(500)->milliseconds();

                continue;
            }

            $budget->observe($response, $sentAt);
            $this->recordRequest($endpoint, $attempt, $response, $started, $params);

            if ($response->serverError() && ! $response->header('Retry-After') && $attempt < 2) {
                Sleep::for(500)->milliseconds();

                continue;
            }

            if (! $response->successful()) {
                throw new RuntimeException("API call to {$endpoint} failed with status {$response->status()}");
            }

            $json = $response->json();
            if (! is_array($json) || ! isset($json['response']) || ! is_array($json['response']) || ! empty($json['errors'])) {
                throw new RuntimeException("API call to {$endpoint} returned an invalid payload or API errors.");
            }

            return $json;
        }

        throw new RuntimeException('API Football retry limit reached.');
    }

    private function recordRequest(string $endpoint, int $attempt, ?Response $response, int $started, array $params, int $cached = 0): void
    {
        $caller = app(FootballApiContext::class)->caller();
        if (str_contains($caller, $this->apiKey) || ! preg_match('/^[a-zA-Z0-9_:\\\\> .-]+$/D', $caller)) {
            $caller = 'application';
        }
        $service = 'application';
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 20) as $frame) {
            $class = $frame['class'] ?? '';
            if (str_starts_with($class, 'App\\') && $class !== self::class) {
                $service = class_basename($class);
                break;
            }
        }
        $pair = null;
        if (isset($params['league'],$params['season'])) {
            $pair = (int) $params['league'].':'.(int) $params['season'];
        } elseif (isset($params['fixture']) || isset($params['ids']) || ($endpoint === '/fixtures' && isset($params['id']))) {
            $ids = explode('-', (string) ($params['fixture'] ?? $params['ids'] ?? $params['id']));
            $games = DB::table('fixtures')->join('leagues', 'leagues.id', '=', 'fixtures.league_id')->whereIn('fixtures.external_id', $ids)->get(['leagues.external_id', 'fixtures.season']);
            $pairs = $games->map(fn ($g) => $g->external_id.':'.$g->season)->unique();
            if ($pairs->count() === 1 && count($ids) === $games->count()) {
                $pair = $pairs->first();
            }
        }
        $items = $response?->json('response');
        $quota = $response ? ApiQuota::fromResponse($response) : null;
        $result = match (true) {
            ! $attempt => 'cache',! $response => 'connection',! $response->successful() => 'http_error',! is_array($items) || ! empty($response->json('errors')) => 'api_error',! $items => 'empty',default => 'success'
        };
        DB::table('football_requests')->insert([
            'created_at' => now(), 'endpoint' => $endpoint, 'caller' => substr($caller, 0, 240), 'service' => $service, 'competition' => $pair, 'result' => $result, 'attempt' => $attempt, 'status' => $response?->status(), 'duration_ms' => (int) round((hrtime(true) - $started) / 1000000), 'records' => is_array($items) ? count($items) : $cached, 'page' => $params['page'] ?? null, 'daily_left' => $quota?->dailyRemaining, 'minute_left' => $quota?->minuteRemaining,
        ]);
        if (! $attempt) {
            return;
        }
        app(FootballApiBudget::class)->recordUsage($endpoint, $caller);
        Log::info('football_api.request', [
            'endpoint' => $endpoint,
            'calls' => 1,
            'caller' => $caller,
            'duration_ms' => round((hrtime(true) - $started) / 1_000_000, 2),
            'timestamp' => now('UTC')->toIso8601String(),
            'status' => $response?->status(),
            'attempt' => $attempt,
            'daily_remaining' => $quota?->dailyRemaining === null ? null : (string) $quota->dailyRemaining,
            'minute_remaining' => $quota?->minuteRemaining,
            'api_error' => $response ? ! empty($response->json('errors')) : false,
        ]);
    }

    private function call(string $endpoint, array $params = []): array
    {
        return $this->responseItems($this->rawCall($endpoint, $params));
    }

    private function callAllPages(string $endpoint, array $params = []): array
    {
        $json = $this->rawCall($endpoint, [...$params, 'page' => 1]);
        $results = $this->responseItems($json);
        $totalPages = $this->totalPages($json);
        $this->pageCount = $totalPages;

        if ($totalPages > 500 || ($json['paging']['current'] ?? 1) != 1) {
            throw new RuntimeException('Invalid pagination.');
        }
        for ($page = 2; $page <= $totalPages; $page++) {
            $json = $this->rawCall($endpoint, [...$params, 'page' => $page]);
            if (($json['paging']['current'] ?? $page) != $page || ($json['paging']['total'] ?? $totalPages) != $totalPages) {
                throw new RuntimeException('Inconsistent pagination.');
            }
            $results = [...$results, ...$this->responseItems($json)];
        }

        return $results;
    }

    private function configString(string $key): string
    {
        $value = config($key);

        if (! is_string($value) || $value === '') {
            throw new RuntimeException('API Football configuratie ontbreekt of is ongeldig.');
        }

        return $value;
    }

    private function httpClient(): PendingRequest
    {
        return Http::withHeaders([
            self::API_KEY_HEADER => $this->apiKey,
        ])
            ->withoutRedirecting()->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::REQUEST_TIMEOUT_SECONDS);
    }

    private function url(string $endpoint): string
    {
        return "{$this->baseUrl}{$endpoint}";
    }

    private function responseItems(array $json): array
    {
        $response = $json['response'] ?? [];

        return is_array($response) ? $response : [];
    }

    private function totalPages(array $json): int
    {
        $totalPages = $json['paging']['total'] ?? 1;

        if (filter_var($totalPages, FILTER_VALIDATE_INT) === false || $totalPages < 0) {
            throw new RuntimeException('Invalid pagination metadata.');
        }

        return max(1, (int) $totalPages);
    }
}
