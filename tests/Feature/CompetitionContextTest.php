<?php

use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use App\Models\User;
use App\Support\Competition\CompetitionContext;

test('the competition context includes every league with fixtures in the configured season', function () {
    $firstLeague = League::create([
        'external_id' => 1001,
        'name' => 'Premier League',
        'type' => 'League',
    ]);
    $secondLeague = League::create([
        'external_id' => 1002,
        'name' => 'Domestic Cup',
        'type' => 'Cup',
    ]);
    $otherSeasonLeague = League::create([
        'external_id' => 1003,
        'name' => 'Older League',
        'type' => 'League',
    ]);
    $homeTeam = Team::create(['name' => 'Home Team', 'logo_url' => 'home.svg']);
    $awayTeam = Team::create(['name' => 'Away Team', 'logo_url' => 'away.svg']);

    foreach ([$firstLeague, $secondLeague] as $index => $league) {
        Fixture::create([
            'external_id' => 2000 + $index,
            'league_id' => $league->id,
            'home_team_id' => $homeTeam->id,
            'away_team_id' => $awayTeam->id,
            'round_name' => 'Round 1',
            'season' => config('services.api_football.season'),
            'match_date' => '2026-06-12 20:00:00',
            'status_long' => 'Not Started',
        ]);
    }

    Fixture::create([
        'external_id' => 2003,
        'league_id' => $otherSeasonLeague->id,
        'home_team_id' => $homeTeam->id,
        'away_team_id' => $awayTeam->id,
        'round_name' => 'Round 1',
        'season' => config('services.api_football.season') - 1,
        'match_date' => '2025-06-12 20:00:00',
        'status_long' => 'Not Started',
    ]);

    expect(app(CompetitionContext::class)->leagueIds())
        ->toEqualCanonicalizing([$firstLeague->id, $secondLeague->id]);

    $season = (int) config('services.api_football.season');
    Fixture::where('external_id', 2000)->firstOrFail()->replicate()->fill(['external_id' => 2004, 'season' => $season + 1])->save();
    config(['api-football.competitions' => '1001:'.$season]);
    $this->actingAs(User::factory()->create());
    $this->get(route('home'))->assertInertia(fn ($page) => $page->has('competitions', 1)->where('competitions.0.season', $season));
    $this->get(route('competitions.index'))->assertInertia(fn ($page) => $page
        ->has('internationalCompetitions.data', 1)->where('internationalCompetitions.data.0.season', $season));
    $this->get(route('competitions.show', $firstLeague))->assertInertia(fn ($page) => $page->where('competition.season', $season));
    $this->get(route('competitions.show', $secondLeague))->assertNotFound();
});

test('the competition context falls back to the current season when its setting is invalid', function () {
    config()->set('services.api_football.season', 'year');

    expect(app(CompetitionContext::class)->season())
        ->toBe((int) now('Europe/Brussels')->format('Y'));
});
