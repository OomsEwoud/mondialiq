<?php

namespace App\Support\Competition;

use App\Models\League;
use App\Services\Football\DataSettings;
use Illuminate\Database\Eloquent\Builder;

class CompetitionContext
{
    public function leagueIds(): array
    {
        return League::query()
            ->whereHas('fixtures', fn ($query) => $this->visible($query))
            ->pluck('id')
            ->all();
    }

    public function directory(): Builder
    {
        $query = League::query();
        if (DataSettings::explicit()) {
            $query->whereHas('fixtures', fn (Builder $fixtures) => $this->configured($fixtures));
        }

        return $query->withMax(['fixtures as directory_season' => fn (Builder $fixtures) => DataSettings::explicit()
            ? $this->configured($fixtures)
            : $this->withoutArchive($fixtures)], 'season');
    }

    public function visible(Builder $query): Builder
    {
        if (! DataSettings::explicit()) {
            return $this->withoutArchive($query->where('season', $this->season()));
        }

        return $this->configured($query);
    }

    public function configured(Builder $query): Builder
    {
        return $this->withoutArchive($query->forConfiguredCompetition());
    }

    public function withoutArchive(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ml_import_batches as history')
            ->join('leagues as archived', 'archived.external_id', '=', 'history.provider_league_id')
            ->whereColumn('archived.id', 'fixtures.league_id')->whereColumn('history.season', 'fixtures.season'));
    }

    public function season(): int
    {
        $season = (int) config('services.api_football.season');

        return $season > 0 ? $season : (int) now('Europe/Brussels')->format('Y');
    }
}
