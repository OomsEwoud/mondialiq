<?php

namespace App\Services\Prediction;

use stdClass;

final class LiveModelMetrics
{
    private array $groups = [];

    public function observe(stdClass $row): void
    {
        $proof = json_decode($row->ai_publication, true);
        $model = $proof['model'] ?? null;
        $p = [$row->home_chance, $row->draw_chance, $row->away_chance];
        if (! is_string($model) || ! in_array($proof['source'] ?? null, ['local', 'openai', 'benchmark'], true)
            || count(array_filter($p, 'is_numeric')) !== 3 || min($p) < 0 || max($p) > 100 || abs(array_sum($p) - 100) > 0.011
            || ($proof['source'] !== 'benchmark' && ($row->home_goals === null || $row->away_goals === null))) {
            return;
        }
        $p = array_map(fn ($v) => $v / 100, $p);
        $actual = 1 + ($row->fulltime_away_goals <=> $row->fulltime_home_goals);
        $pick = array_search(max($p), $p, true);
        $hit = (int) ($actual === $pick);
        $key = json_encode([$model, $row->league_id, $row->season], JSON_THROW_ON_ERROR);
        $this->groups[$key] ??= ['model' => $model, 'competition' => $row->league_name, 'season' => $row->season, 'n' => 0, 'accuracy' => 0, 'brier' => 0, 'logLoss' => 0, 'mae' => 0, 'exact' => 0, 'bins' => []];
        $stats = &$this->groups[$key];
        $stats['n']++;
        $stats['accuracy'] += $hit;
        foreach ($p as $index => $chance) {
            $stats['brier'] += ($chance - (int) ($actual === $index)) ** 2;
        }
        $stats['logLoss'] -= log(max(1e-15, $p[$actual]));
        if ($proof['source'] !== 'benchmark') {
            $error = abs($row->home_goals - $row->fulltime_home_goals) + abs($row->away_goals - $row->fulltime_away_goals);
            $stats['mae'] += $error / 2;
            $stats['exact'] += (int) ($error == 0);
        } else {
            $stats['mae'] = $stats['exact'] = null;
        }
        $bucket = min(9, (int) floor(max($p) * 10));
        $stats['bins'][$bucket] = ($stats['bins'][$bucket] ?? 0) + max($p) - $hit;
    }

    public function report(): array
    {
        $reports = [];
        foreach ($this->groups as $stats) {
            $stats['ece'] = array_sum(array_map('abs', $stats['bins']));
            unset($stats['bins']);
            foreach (['accuracy', 'brier', 'logLoss', 'mae', 'exact', 'ece'] as $name) {
                if ($stats[$name] !== null) {
                    $stats[$name] = round($stats[$name] / $stats['n'], 4);
                }
            }
            $reports[] = $stats;
        }

        return $reports;
    }
}
