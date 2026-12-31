<?php

namespace App\Concerns\FootballApi;

trait FixtureEndpoints
{
    public function getLiveLeagues(array $leagues): array
    {
        if (! $leagues || count($leagues) > 20 || array_filter($leagues, fn ($id) => ! is_int($id) || $id < 1)) {
            throw new \InvalidArgumentException('Invalid live leagues.');
        }
        sort($leagues);

        return $this->call('/fixtures', ['live' => implode('-', array_unique($leagues)), 'timezone' => 'Europe/Brussels']);
    }

    public function getFixtureInjuries(int $fixture): array
    {
        return $this->callAllPages('/injuries', ['fixture' => $fixture]);
    }

    public function getHistoricalFixtures(int $leagueId, int $season): array
    {
        $json = $this->rawCall('/fixtures', ['league' => $leagueId, 'season' => $season, 'timezone' => 'UTC']);
        if (($json['paging']['current'] ?? null) !== 1 || ($json['paging']['total'] ?? null) !== 1
            || ($json['results'] ?? null) !== count($json['response'])) {
            throw new \RuntimeException('Historical fixtures response is incomplete; no completion marker saved.');
        }

        return $json['response'];
    }

    public function getFixturesInWindow(int $leagueId, int $season, string $from, string $to): array
    {
        return $this->call('/fixtures', [
            'league' => $leagueId, 'season' => $season, 'from' => $from, 'to' => $to, 'timezone' => 'Europe/Brussels',
        ]);
    }

    public function getFixturesByIds(array $fixtureIds): array
    {
        if ($fixtureIds === [] || count($fixtureIds) > 20) {
            throw new \InvalidArgumentException('Fixture batches require between 1 and 20 IDs.');
        }

        return $this->call('/fixtures', [
            'ids' => implode('-', array_unique(array_map('intval', $fixtureIds))),
            'timezone' => 'Europe/Brussels',
        ]);
    }

    public function getFixtures(int $leagueId, int $season): array
    {
        return $this->call('/fixtures', [
            'league' => $leagueId,
            'season' => $season,
            'timezone' => 'Europe/Brussels',
        ]);
    }

    public function getFixture(int $fixtureId): array
    {
        return $this->call('/fixtures', [
            'id' => $fixtureId,
            'timezone' => 'Europe/Brussels',
        ]);
    }

    public function getHeadToHead(int $team1Id, int $team2Id): array
    {
        return $this->call('/fixtures/headtohead', ['h2h' => "{$team1Id}-{$team2Id}"]);
    }

    public function getFixtureStats(int $fixtureId): array
    {
        return $this->call('/fixtures/statistics', ['fixture' => $fixtureId]);
    }

    public function getFixtureEvents(int $fixtureId): array
    {
        return $this->call('/fixtures/events', ['fixture' => $fixtureId]);
    }

    public function getFixtureLineups(int $fixtureId): array
    {
        return $this->call('/fixtures/lineups', ['fixture' => $fixtureId]);
    }

    public function getFixturePlayersStats(int $fixtureId): array
    {
        return $this->call('/fixtures/players', ['fixture' => $fixtureId]);
    }

    public function getInjuries(int $leagueId, int $season): array
    {
        return $this->call('/injuries', ['league' => $leagueId, 'season' => $season]);
    }

    public function getFixturePrediction(int $fixtureId): array
    {
        return $this->call('/predictions', ['fixture' => $fixtureId]);
    }

    public function getVenue(int $venueId): array
    {
        return $this->call('/venues', ['id' => $venueId]);
    }
}
