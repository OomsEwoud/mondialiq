<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Services\Apis\FootballApiBudget;
use App\Services\Football\CompetitionConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class FootballHealth extends Command
{
    protected $signature = 'football:health';

    protected $description = 'Inspecteer lokale kalender, liveversheid, quotum en publicaties zonder netwerkverkeer';

    public function handle(FootballApiBudget $budget): int
    {
        $last = Cache::get('forecast:last-cycle');
        $issues = [];
        if (! $last || $last['at'] < now()->subMinutes(35)->timestamp || $last['counts']['failed'] > 0) {
            $issues[] = 'forecast_cycle';
        }
        if (in_array($budget->status(), ['EXHAUSTED', 'UNKNOWN'], true)) {
            $issues[] = 'quota';
        }
        $counts = [];
        $now = now('Europe/Brussels');
        foreach (CompetitionConfig::configured() as $pair) {
            $games = $pair->constrain(Fixture::query())->whereNotNull('external_id')->whereNotBetween('external_id', [99000000, 99000999]);
            $counts[$pair->key()] = [
                'fixtures' => (clone $games)->count(),
                'stale_live' => (clone $games)->inProgress()->where(fn ($q) => $q->whereNull('fixture_basics_synced_at')->orWhere('fixture_basics_synced_at', '<', now()->subMinutes(5)))->count(),
                'late_start' => (clone $games)->notStarted()->whereBetween('match_date', [$now->copy()->subHours(6), $now->copy()->subMinutes(10)])->count(),
                'missing_forecast' => (clone $games)->notStarted()->whereBetween('match_date', [$now, $now->copy()->addHour()])->whereDoesntHave('predictions', fn ($q) => $q->where('source', 'ai')->whereNotNull('ai_publication'))->count(),
                'missing_result' => (clone $games)->finished()->where(fn ($q) => $q->whereNull('fulltime_home_goals')->orWhereNull('fulltime_away_goals'))->count(),
            ];
            $row = $counts[$pair->key()];
            if (! $row['fixtures'] || array_sum($row) > $row['fixtures']) {
                $issues[] = $pair->key();
            }
        }
        $this->line(json_encode(['issues' => $issues, 'quota' => $budget->status(), 'remaining' => $budget->effectiveRemaining(), 'cycle' => $last, 'pairs' => $counts], JSON_THROW_ON_ERROR));

        return $issues ? self::FAILURE : self::SUCCESS;
    }
}
