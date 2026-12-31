<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Support\Competition\CompetitionContext;
use Carbon\CarbonImmutable;
use RuntimeException;

final class LocalPoisson
{
    public const VERSION = 'poisson-1';

    private const PRIOR_GAMES = 5;

    public function forecast(Fixture $game): array
    {
        if (! app(CompetitionContext::class)->configured(Fixture::query())->whereKey($game->id)->exists()) {
            throw new RuntimeException('unavailable_competition');
        }
        $asOf = CarbonImmutable::now('UTC');
        $cutoff = $asOf->subHours(4)->setTimezone('Europe/Brussels');
        $history = Fixture::query()->where('league_id', $game->league_id)->where('season', $game->season)
            ->whereNotNull('external_id')->whereNotBetween('external_id', [99000000, 99000999])
            ->where('status_short', 'FT')->where('match_date', '<', $cutoff)
            ->where('created_at', '<', $asOf)->where('updated_at', '<', $asOf)
            ->where(fn ($q) => $q->whereNull('fixture_basics_synced_at')->orWhere('fixture_basics_synced_at', '<', $asOf))
            ->whereBetween('fulltime_home_goals', [0, 30])->whereBetween('fulltime_away_goals', [0, 30])
            ->whereColumn('home_team_id', '!=', 'away_team_id')->orderBy('match_date')->orderBy('id')
            ->get(['id', 'match_date', 'home_team_id', 'away_team_id', 'fulltime_home_goals', 'fulltime_away_goals', 'updated_at']);
        if ($history->count() < 10 || $game->home_team_id === $game->away_team_id) {
            throw new RuntimeException('insufficient_data');
        }
        $rates = [];
        foreach (['home', 'away'] as $side) {
            $other = $side === 'home' ? 'away' : 'home';
            $goals = 'fulltime_'.$side.'_goals';
            $mean = $history->avg($goals);
            $attack = $history->where($side.'_team_id', $game->{$side.'_team_id'});
            $defence = $history->where($other.'_team_id', $game->{$other.'_team_id'});
            $rates[] = max(0.15, min(5, ($attack->sum($goals) + $defence->sum($goals) + 2 * self::PRIOR_GAMES * $mean)
                / ($attack->count() + $defence->count() + 2 * self::PRIOR_GAMES)));
        }
        $prob = ['home' => 0.0, 'draw' => 0.0, 'away' => 0.0];
        $best = [];
        $p = exp(-$rates[0]);
        for ($h = 0; $h <= 20; $h++) {
            $q = exp(-$rates[1]);
            for ($a = 0; $a <= 20; $a++) {
                $outcome = $h === $a ? 'draw' : ($h > $a ? 'home' : 'away');
                $prob[$outcome] += $p * $q;
                if ($p * $q > ($best[$outcome][0] ?? -1)) {
                    $best[$outcome] = [$p * $q, $h, $a];
                }
                $q *= $rates[1] / ($a + 1);
            }
            $p *= $rates[0] / ($h + 1);
        }
        $winner = array_search(max($prob), $prob, true);
        [, $home,$away] = $best[$winner];
        $total = array_sum($prob);
        $chances = array_map(fn ($v) => round($v * 100 / $total, 2), $prob);
        $chances[$winner] = round($chances[$winner] + 100 - array_sum($chances), 2);

        return [[
            'predicted_outcome' => $winner, 'predicted_home_score' => $home, 'predicted_away_score' => $away,
            'home_chance' => $chances['home'], 'draw_chance' => $chances['draw'], 'away_chance' => $chances['away'],
            'confidence' => $chances[$winner], 'explanation' => 'Poisson-inschatting op basis van '.$history->count().' eerdere competitiewedstrijden. Geen garantie.',
        ], [
            'source' => 'local', 'model' => self::VERSION, 'as_of' => $asOf->toIso8601String(),
            'history_count' => $history->count(), 'input_sha256' => hash('sha256', $history->toJson()),
            'rates' => $rates, 'prior_games' => self::PRIOR_GAMES, 'league_id' => $game->league_id, 'season' => $game->season,
        ]];
    }
}
