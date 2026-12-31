<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Support\Competition\CompetitionContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ForecastHistory
{
    public const PROVIDER = 'api-football-v3';

    public static function recordShadow(Fixture $fixture, string $model, array $percent, CarbonImmutable $availableAt): bool
    {
        if (! preg_match('/^(ml|ensemble)-[a-z0-9._-]{1,48}$/D', $model) || $availableAt->isFuture() || count($percent) !== 3 || array_diff(['home', 'draw', 'away'], array_keys($percent)) || count(array_filter($percent, 'is_numeric')) !== 3 || min($percent) < 0 || max($percent) > 100 || abs(array_sum($percent) - 100) > 0.011) {
            throw new RuntimeException('Invalid shadow forecast.');
        }

        return DB::transaction(function () use ($fixture, $model, $percent, $availableAt) {
            $game = Fixture::lockForUpdate()->findOrFail($fixture->id);
            $fields = ['league_id', 'season', 'home_team_id', 'away_team_id'];
            if ($fixture->kickoffAt() !== $game->kickoffAt() || $game->only($fields) !== $fixture->only($fields) || ! app(CompetitionContext::class)->configured(Fixture::query())->whereKey($game->id)->exists()) {
                return false;
            }

            return self::append($game, $model, CarbonImmutable::now('UTC'), ['identity' => $game->only($fields), 'available_at' => $availableAt->utc()->toIso8601String(), 'prediction' => ['percent' => $percent]]);
        });
    }

    public static function storeProvider(Fixture $game, ?Fixture $expected, string $observed, array $response): bool
    {
        $time = CarbonImmutable::parse($observed)->utc();
        $fields = ['league_id', 'season', 'home_team_id', 'away_team_id'];
        if (! $expected || ! $game->acceptsPredictions() || ! $time->lt($game->kickoffAt()) || $time->isFuture() || $game->kickoffAt() !== $expected->kickoffAt() || $game->only($fields) !== $expected->only($fields)) {
            return false;
        }
        foreach (['home', 'away'] as $side) {
            $id = data_get($response, "0.teams.$side.id");
            if ($id !== null && $id != $game->{$side.'Team'}->external_id) {
                throw new RuntimeException('Prediction team mismatch.');
            }
        }
        if (count($response) !== 1) {
            throw new RuntimeException('Ambiguous provider response.');
        }
        $payload = ['identity' => $game->only($fields), 'prediction' => $response[0]['predictions']];

        return self::append($game, self::PROVIDER, $time, $payload);
    }

    private static function append(Fixture $game, string $model, CarbonImmutable $time, array $payload): bool
    {
        if (! $game->acceptsPredictions() || $time->isFuture() || $time->gte($game->kickoffAt())) {
            return false;
        }
        $entry = ['fixture_id' => $game->id, 'model' => $model, 'observed_at' => $time->utc()->toDateTimeString(), 'kickoff' => $game->kickoffAt()];
        $q = DB::table('football_snapshots');
        if ((clone $q)->where('fixture_id', $game->id)->where('model', $model)->where('observed_at', '>=', $entry['observed_at'])->lockForUpdate()->first()) {
            return false;
        }

        return $q->insert([...$entry, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'checksum' => self::digest($entry, $payload)]);
    }

    private static function digest(array $entry, array $payload): string
    {
        $sort = function (array &$data) use (&$sort) {
            ksort($data);
            foreach ($data as &$v) {
                if (is_array($v)) {
                    $sort($v);
                }
            }
        };
        $sort($payload);

        return hash('sha256', json_encode([$entry['fixture_id'], $entry['model'], $entry['observed_at'], $entry['kickoff'], $payload], JSON_THROW_ON_ERROR));
    }

    private static function chances(object $snapshot, Fixture $game): ?array
    {
        $d = json_decode($snapshot->payload, true);
        if (! is_array($d) || $snapshot->kickoff !== $game->kickoffAt() || ! hash_equals($snapshot->checksum, self::digest((array) $snapshot, $d)) || ! CarbonImmutable::parse($snapshot->observed_at, 'UTC')->lt($game->kickoffAt())) {
            return null;
        }
        foreach (['league_id', 'season', 'home_team_id', 'away_team_id'] as $field) {
            if (($d['identity'][$field] ?? null) !== $game->$field) {
                return null;
            }
        }
        $p = [];
        foreach (['home', 'draw', 'away'] as $side) {
            $v = data_get($d, "prediction.percent.$side");
            if (! is_scalar($v) || ! preg_match('/^\d{1,3}(\.\d+)?%?$/D', (string) $v)) {
                return null;
            }
            $p[] = (float) $v;
        }

        return max($p) <= 100 && abs(array_sum($p) - 100) < 0.011 ? $p : null;
    }

    public function report(): array
    {
        $groups = [];
        $games = Fixture::query()->whereIn('status_short', Fixture::FINISHED_STATUS_SHORTS)->whereNotNull('fulltime_home_goals')->whereNotNull('fulltime_away_goals')->whereNotBetween('external_id', [99000000, 99000999])
            ->whereIn('id', DB::table('football_snapshots')->select('fixture_id'))->with(['league', 'aiPrediction']);
        $games->chunkById(200, function ($games) use (&$groups) {
            $snapshots = DB::table('football_snapshots')->whereIn('fixture_id', $games->modelKeys())->orderByDesc('observed_at')->get()->groupBy('fixture_id');
            foreach ($games as $game) {
                $pick = $game->aiPrediction;
                $proof = $pick?->ai_publication;
                if (! $game->hasStarted() || ! $pick || ($proof['source'] ?? null) !== 'local' || ($proof['league_id'] ?? null) !== $game->league_id || ($proof['season'] ?? null) !== $game->season || ! AiPublication::matches($pick, $proof, $game->kickoffAt(), [$game->home_team_id, $game->away_team_id])) {
                    continue;
                }
                $ref = CarbonImmutable::parse($proof['published_at'])->utc();
                $base = [$pick->home_chance, $pick->draw_chance, $pick->away_chance];
                if (count(array_filter($base, 'is_numeric')) !== 3 || abs(array_sum($base) - 100) > 0.011 || min($base) < 0) {
                    continue;
                }
                $seen = [];
                foreach ($snapshots->get($game->id, []) as $s) {
                    if ($s->observed_at < $ref->subHour()->toDateTimeString() || $s->observed_at > $ref->toDateTimeString()) {
                        continue;
                    }
                    if (isset($seen[$s->model]) || ! ($p = self::chances($s, $game))) {
                        continue;
                    }
                    $seen[$s->model] = true;
                    $key = $proof['model'].' ↔ '.$s->model;
                    $groups[$key] ??= new LiveModelMetrics;
                    foreach ([$proof['model'] => $base, $s->model => $p] as $model => $values) {
                        $groups[$key]->observe((object) ['ai_publication' => json_encode(['model' => $model, 'source' => 'benchmark']), 'home_chance' => $values[0], 'draw_chance' => $values[1], 'away_chance' => $values[2], 'league_id' => $game->league_id, 'league_name' => $game->league->name, 'season' => $game->season, 'fulltime_home_goals' => $game->fulltime_home_goals, 'fulltime_away_goals' => $game->fulltime_away_goals]);
                    }
                }
            }
        });

        return array_map(fn ($m) => $m->report(), $groups);
    }
}
