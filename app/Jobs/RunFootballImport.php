<?php

namespace App\Jobs;

use App\Services\Apis\ApiPriority;
use App\Services\Apis\FootballApiBudget;
use App\Services\Apis\FootballApiBudgetExceeded;
use App\Services\Apis\FootballApiContext;
use App\Services\Apis\FootballApiService;
use App\Services\Football\CompetitionConfig;
use App\Services\Football\ImportManager;
use App\Services\MachineLearning\HistoricalDataImporter;
use App\Services\MachineLearning\HistoricalFixtureContract;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class RunFootballImport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 960;

    public function __construct(public int $id, public int $generation)
    {
        $this->onConnection('football')->onQueue('football');
    }

    public function uniqueId(): string
    {
        return $this->id.':'.$this->generation;
    }

    private function row(): Builder
    {
        return DB::table('football_imports')->where('id', $this->id)->where('generation', $this->generation);
    }

    private function update(array $data): void
    {
        $this->row()->where('state', 'running')->update([...$data, 'updated_at' => now()]);
    }

    public function handle(HistoricalDataImporter $importer, FootballApiContext $context, FootballApiService $api, FootballApiBudget $budget): void
    {
        if (! $this->row()->where('state', 'queued')->update(['state' => 'running', 'updated_at' => now()])) {
            return;
        }
        $context->push(self::class);
        $lock = Cache::lock('football:archive-job:'.$this->id, 960);
        if (! $lock->get()) {
            $context->pop();
            $this->update(['state' => 'deferred', 'reason' => 'lock']);

            return;
        }
        try {
            $r = $this->row()->first();
            if (! $r) {
                return;
            }
            $types = json_decode($r->datasets, true);
            $plan = app(ImportManager::class)->plan($r->pair, $types);
            $pair = CompetitionConfig::configured($r->pair)[0];
            if ($plan['base'] && (! $plan['capacity'] || ! $budget->available(ApiPriority::Background))) {
                throw new FootballApiBudgetExceeded(false);
            }
            $result = $importer->run($pair, continue: function (int $done, int $total): bool {
                $this->update(['processed' => $done, 'expected' => $total]);

                return $this->row()->where('state', 'running')->exists();
            });
            if ($result['status'] === 'paused') {
                return;
            }
            if (! in_array($result['status'], ['imported', 'already_imported'], true)) {
                throw new FootballApiBudgetExceeded(false);
            }
            $b = $importer->latest($pair);
            $total = count($b->payload);
            $this->update(['processed' => $total, 'expected' => $total]);
            if (count($types) > 1) {
                $contract = app(HistoricalFixtureContract::class);
                $items = collect($b->payload)->whereIn('fixture.status.short', ['FT', 'AET', 'PEN'])->keyBy('fixture.id');
                $total = $items->count();
                $stored = DB::table('football_import_details')->where('import_id', $this->id);
                foreach ((clone $stored)->cursor() as $saved) {
                    if (! $items->has($saved->external_id) || ! hash_equals($saved->checksum, $contract->checksum(json_decode($saved->payload, true)))) {
                        throw new RuntimeException('Invalid checkpoint.');
                    }
                    $items->forget($saved->external_id);
                }
                foreach ($items->chunk(20) as $chunk) {
                    if (! $this->row()->where('state', 'running')->exists()) {
                        return;
                    }
                    if ($budget->status() !== 'HEALTHY') {
                        throw new FootballApiBudgetExceeded(false);
                    }
                    $rows = $context->withPriority(ApiPriority::Background, fn () => $api->getFixturesByIds($chunk->keys()->all()));
                    $inserts = [];
                    foreach ($rows as $item) {
                        $id = data_get($item, 'fixture.id');
                        $source = $chunk->get($id);
                        if (! $source || isset($inserts[$id])) {
                            throw new RuntimeException('Unexpected fixture.');
                        }
                        foreach (['league.id', 'league.season', 'teams.home.id', 'teams.away.id', 'fixture.timestamp', 'score.fulltime.home', 'score.fulltime.away'] as $path) {
                            if (data_get($source, $path) !== data_get($item, $path)) {
                                throw new RuntimeException('Identity conflict.');
                            }
                        }
                        $payload = [];
                        foreach (array_diff($types, ['results']) as $type) {
                            if (! is_array($item[$type] ?? null)) {
                                throw new RuntimeException('Missing dataset.');
                            }
                            $payload[$type] = $item[$type];
                        }
                        $inserts[$id] = ['import_id' => $this->id, 'external_id' => $id, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'checksum' => $contract->checksum($payload), 'fetched_at' => $api->fetchedAt() ? CarbonImmutable::parse($api->fetchedAt())->utc() : now()];
                    }
                    if (count($inserts) !== $chunk->count()) {
                        throw new RuntimeException('Incomplete detail batch.');
                    }
                    DB::transaction(function () use ($inserts, $stored) {
                        if (! $this->row()->where('state', 'running')->lockForUpdate()->first()) {
                            return;
                        }
                        DB::table('football_import_details')->insert(array_values($inserts));
                        $this->update(['enriched' => (clone $stored)->count()]);
                    });
                    if (! $this->row()->where('state', 'running')->exists()) {
                        return;
                    }
                    if ((clone $stored)->count() >= $total) {
                        break;
                    }
                }
                if ((clone $stored)->count() !== $total) {
                    throw new RuntimeException('Incomplete details.');
                }
            }
            $this->update(['state' => 'completed', 'reason' => null]);
        } catch (FootballApiBudgetExceeded) {
            $this->update(['state' => 'deferred', 'reason' => 'quota/lock']);
        } catch (Throwable $e) {
            $this->update(['state' => 'failed', 'reason' => class_basename($e)]);
        } finally {
            $lock->release();
            $context->pop();
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->row()->whereIn('state', ['running', 'queued'])->update(['state' => 'failed', 'reason' => 'worker', 'updated_at' => now()]);
    }
}
