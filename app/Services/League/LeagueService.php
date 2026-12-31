<?php

namespace App\Services\League;

use App\Models\Country;
use App\Models\League;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LeagueService
{
    public function storeLeagues(array $leaguesData): void
    {
        $countries = Country::query()->pluck('id', 'name');

        foreach ($leaguesData as $leagueData) {
            $leaguePayload = $this->leaguePayload($leagueData);

            if ($leaguePayload === null) {
                continue;
            }

            foreach ($leagueData['seasons'] ?? [] as $season) {
                if (! is_int($season['year'] ?? null) || $season['year'] < 1900 || $season['year'] > 2100) {
                    continue;
                }
                $rows[] = ['provider_id' => $leaguePayload['external_id'], 'name' => $leaguePayload['name'], 'season' => $season['year'], 'current' => ($season['current'] ?? false) === true, 'starts' => $season['start'] ?? null, 'coverage' => json_encode($season['coverage'] ?? [], JSON_THROW_ON_ERROR), 'observed_at' => now()];
            }
            League::query()->updateOrCreate(
                $this->leagueIdentity($leaguePayload),
                $this->leagueAttributes($leaguePayload, $countries),
            );
        }
        foreach (array_chunk($rows ?? [], 200) as $chunk) {
            DB::table('football_seasons')->upsert($chunk, ['provider_id', 'season'], ['name', 'current', 'starts', 'coverage', 'observed_at']);
        }
    }

    private function leaguePayload(array $leagueData): ?array
    {
        $externalId = data_get($leagueData, 'league.id');
        $name = data_get($leagueData, 'league.name');
        $type = data_get($leagueData, 'league.type');

        if (! is_numeric($externalId) || ! is_string($name) || $name === '' || ! is_string($type) || $type === '') {
            return null;
        }

        return [
            'external_id' => (int) $externalId,
            'name' => $name,
            'type' => $type,
            'logo_url' => data_get($leagueData, 'league.logo'),
            'country' => data_get($leagueData, 'country.name'),
        ];
    }

    private function leagueIdentity(array $leagueData): array
    {
        return [
            'external_id' => $leagueData['external_id'],
        ];
    }

    private function leagueAttributes(array $leagueData, Collection $countries): array
    {
        return [
            'name' => $leagueData['name'],
            'type' => $leagueData['type'],
            'logo_url' => $leagueData['logo_url'],
            'country_id' => $this->countryId($leagueData, $countries),
        ];
    }

    private function countryId(array $leagueData, Collection $countries): ?int
    {
        $country = $leagueData['country'];

        if (! is_string($country) || $country === '') {
            return null;
        }

        $countryId = $countries[$country] ?? null;

        return is_numeric($countryId) ? (int) $countryId : null;
    }
}
