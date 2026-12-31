<?php

namespace App\Services\Football;

use App\Models\Fixture;
use App\Models\MlImportBatch;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DataSettings
{
    public const MINUTES = ['calendar' => 1440, 'live' => 1, 'events' => 1, 'standings' => 60, 'statistics' => 5, 'lineups' => 15, 'players' => 15, 'injuries' => 360, 'odds' => 360, 'predictions' => 60];

    public const COVERAGE = ['events' => 'fixtures.events', 'statistics' => 'fixtures.statistics_fixtures', 'lineups' => 'fixtures.lineups', 'players' => 'fixtures.statistics_players', 'injuries' => 'injuries', 'standings' => 'standings', 'odds' => 'odds', 'predictions' => 'predictions'];

    public static function get(): array
    {

        try {
            return json_decode(DB::table('football_settings')->where('id', 1)->value('options') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        } catch (QueryException $e) {
            if (! Schema::hasTable('football_settings')) {
                return [];
            }
            throw $e;
        }
    }

    public static function explicit(): bool
    {
        return filled(config('api-football.competitions')) || isset(self::get()['active']);
    }

    public static function save(array $form, int $revision, int $actor): void
    {
        $rules = ['active' => ['present', 'array', 'list', 'max:100'], 'history' => ['present', 'array', 'list', 'max:250'], 'roll' => ['present', 'array', 'list', 'max:100'], 'limit' => ['required', 'integer', Rule::in([100, 7500, 75000, 150000])], 'minute' => ['required', 'integer', 'between:1,450'], 'stop' => ['required', 'integer', 'between:25,95'], 'intervals' => ['required', 'array:'.implode(',', array_keys(self::MINUTES))]];
        foreach (['active', 'history', 'roll'] as $name) {
            $rules[$name.'.*'] = ['string', 'distinct', 'regex:/^[1-9][0-9]{0,8}:(19[0-9]{2}|20[0-9]{2}|2100)$/D'];
        }
        foreach (self::MINUTES as $name => $min) {
            $rules['intervals.'.$name] = ['required', 'integer', function ($key, $value, $fail) use ($min) {
                if ((int) $value !== 0 && ((int) $value < $min || (int) $value > 10080)) {
                    $fail("Minimum $min minuten of 0.");
                }
            }];
        }
        $data = Validator::make($form, $rules)->validate();
        if (array_intersect($data['active'], $data['history']) || array_diff($data['roll'], $data['active']) || (! $data['intervals']['calendar'] && array_sum($data['intervals']))) {
            self::invalid();
        }
        DB::transaction(function () use ($data, $revision, $actor) {
            $row = DB::table('football_settings')->lockForUpdate()->find(1);
            if ($row->revision !== $revision) {
                self::invalid();
            }
            $previous = json_decode($row->options, true);
            if (DB::table('football_imports')->whereIn('state', ['running', 'queued'])->whereNotIn('pair', $data['history'])->exists()) {
                self::invalid();
            }
            foreach ([...$data['active'], ...$data['history']] as $key) {
                $p = CompetitionConfig::configured($key)[0];
                $active = in_array($key, $data['active'], true);
                if (! self::metadata($p) && ! in_array($key, $previous['active'] ?? array_map(fn ($p) => $p->key(), CompetitionConfig::configured()), true) && ! in_array($key, $previous['history'] ?? explode(',', (string) config('api-football.ml_competitions')), true)) {
                    self::invalid();
                }
                if ($active && (MlImportBatch::where('provider_league_id', $p->leagueId)->where('season', $p->season)->exists() || DB::table('football_imports')->where('pair', $key)->exists())) {
                    self::invalid();
                }
                if (! $active && ($p->season >= now('Europe/Brussels')->year || $p->season === (int) config('services.api_football.season') || $p->constrain(Fixture::query())->has('predictions')->exists())) {
                    self::invalid();
                }
            }
            self::persist($data, $revision, $actor);
        });
    }

    public static function advance(): void
    {
        DB::transaction(function () {
            $row = DB::table('football_settings')->lockForUpdate()->find(1);
            $d = json_decode($row->options, true);
            foreach ($d['roll'] ?? [] as $i => $key) {
                $p = CompetitionConfig::configured($key)[0];
                if ($p->season >= 2100 || count($d['active']) >= 100) {
                    continue;
                }
                $next = new CompetitionConfig($p->leagueId, $p->season + 1);
                $m = self::metadata($next);
                if (! $m?->current || ! $m->starts || $m->starts > now('Europe/Brussels')->toDateString() || $m->observed_at < now()->subDays(31)->toDateTimeString() || in_array($next->key(), [...$d['active'], ...$d['history']]) || DB::table('football_imports')->where('pair', $next->key())->exists() || MlImportBatch::where('provider_league_id', $next->leagueId)->where('season', $next->season)->exists()) {
                    continue;
                }
                $d['active'][] = $next->key();
                $d['roll'][$i] = $next->key();
            }
            if ($d !== json_decode($row->options, true)) {
                self::persist($d, $row->revision, null);
            }
        });
    }

    private static function persist(array $data, int $revision, ?int $actor): void
    {
        DB::table('football_settings')->where('id', 1)->update(['options' => json_encode($data, JSON_THROW_ON_ERROR), 'revision' => $revision + 1]);
        self::audit($actor, $actor ? 'configure' : 'season_transition', ['revision' => $revision + 1, ...$data]);
    }

    public static function audit(?int $actor, string $action, array $details): void
    {
        DB::table('football_changes')->insert(['user_id' => $actor, 'action' => $action, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    public static function invalid(): never
    {
        throw ValidationException::withMessages(['settings' => 'Controleer selectie, afhankelijkheden en versie. Herlaad bij een gelijktijdige wijziging.']);
    }

    public static function metadata(CompetitionConfig $p): ?object
    {
        return DB::table('football_seasons')->where('provider_id', $p->leagueId)->where('season', $p->season)->first();
    }

    public static function enabled(CompetitionConfig $p, string $type): bool
    {
        $d = self::get();
        if (isset($d['active']) && (! in_array($p->key(), $d['active'], true) || ! $d['intervals'][$type])) {
            return false;
        }
        if (! isset(self::COVERAGE[$type])) {
            return true;
        }

        return data_get(json_decode(self::metadata($p)?->coverage ?? '{}', true), self::COVERAGE[$type]) !== false;
    }

    public static function due(CompetitionConfig $p, string $type, ?string $last): bool
    {
        return self::enabled($p, $type) && (! $last || $last <= now()->subMinutes((int) (self::get()['intervals'][$type] ?? 0))->toDateTimeString());
    }

    public static function pair(Fixture $f): CompetitionConfig
    {
        return new CompetitionConfig((int) $f->league->external_id, (int) $f->season);
    }
}
