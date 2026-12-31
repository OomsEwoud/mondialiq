<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Services\Prediction\AiPredictionService;
use App\Services\Prediction\LocalPoisson;
use App\Support\Competition\CompetitionContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class PublishForecasts extends Command
{
    protected $signature = 'predictions:publish-local {--dry-run}';

    protected $description = 'Publiceer lokale 1X2-voorspellingen voor de komende 24 uur';

    public function handle(CompetitionContext $context, LocalPoisson $model, AiPredictionService $publisher): int
    {
        $counts = ['ready' => 0, 'published' => 0, 'insufficient_data' => 0, 'stale' => 0, 'failed' => 0];
        $now = now('Europe/Brussels');
        $games = $context->configured(Fixture::query())->notStarted()
            ->whereNotNull('external_id')->whereNotBetween('external_id', [99000000, 99000999])
            ->where('match_date', '>', $now)->where('match_date', '<=', $now->copy()->addDay())
            ->whereDoesntHave('predictions', fn ($q) => $q->where('source', 'ai'));
        foreach ($games->lazyById(100) as $game) {
            if (! $game->fixture_basics_synced_at || $game->fixture_basics_synced_at->lt(now()->subHours(26)) || $game->fixture_basics_synced_at->isFuture()) {
                $counts['stale']++;

                continue;
            }
            try {
                if ($this->option('dry-run')) {
                    $model->forecast($game);
                    $counts['ready']++;
                } else {
                    $publisher->predictLocally($game, $model);
                    $counts['published']++;
                }
            } catch (Throwable $e) {
                $reason = $e->getMessage() === 'insufficient_data' ? 'insufficient_data' : 'failed';
                $counts[$reason]++;
                Log::warning('forecast.skipped', ['fixture_id' => $game->id, 'reason' => $reason, 'error' => $e::class]);
            }
        }
        $this->line(json_encode($counts, JSON_THROW_ON_ERROR));
        if (! $this->option('dry-run')) {
            Cache::put('forecast:last-cycle', ['at' => now()->timestamp, 'counts' => $counts], now()->addDay());
            Log::info('forecast.cycle', $counts);
        }

        return $counts['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
