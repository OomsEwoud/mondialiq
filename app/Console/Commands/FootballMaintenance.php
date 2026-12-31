<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Services\Apis\ApiPriority;
use App\Services\Apis\FootballApiBudget;
use App\Services\Apis\FootballApiService;
use App\Services\Football\DataSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class FootballMaintenance extends Command
{
    protected $signature = 'football:maintenance';

    protected $description = 'Controleer seizoenovergangen en geactiveerde blessuregegevens';

    public function handle(FootballApiService $api, FootballApiBudget $budget): int
    {
        DataSettings::advance();
        $interval = DataSettings::get()['intervals']['injuries'] ?? 0;
        if (! $interval) {
            return self::SUCCESS;
        }
        foreach (Fixture::query()->forConfiguredCompetition()->notStarted()->whereNotNull('external_id')->whereBetween('match_date', [now('Europe/Brussels'), now('Europe/Brussels')->addDays(2)])->with('league')->lazyById(100) as $game) {
            $pair = DataSettings::pair($game);
            if (! DataSettings::enabled($pair, 'injuries') || data_get(json_decode(DataSettings::metadata($pair)?->coverage ?? '{}', true), 'injuries') !== true) {
                continue;
            }
            if ($budget->status() !== 'HEALTHY' || ! $budget->available(ApiPriority::Background)) {
                break;
            }
            $key = 'football:injury:'.$game->id;
            Cache::lock($key, 180)->get(function () use ($game, $api, $interval) {
                if (DB::table('football_injuries')->where('fixture_id', $game->id)->where('observed_at', '>', now()->subMinutes((int) $interval))->exists()) {
                    return;
                }
                $teams = [$game->homeTeam->external_id, $game->awayTeam->external_id];
                $counts = array_fill_keys($teams, 0);
                foreach ($api->getFixtureInjuries($game->external_id) as $row) {
                    $id = data_get($row, 'team.id');
                    if (data_get($row, 'fixture.id') !== $game->external_id || ! isset($counts[$id])) {
                        throw new \RuntimeException('Injury response mismatch.');
                    }
                    $counts[$id]++;
                }
                DB::table('football_injuries')->updateOrInsert(['fixture_id' => $game->id], ['observed_at' => now(), 'home_count' => $counts[$teams[0]], 'away_count' => $counts[$teams[1]]]);
            });
        }

        return self::SUCCESS;
    }
}
