<?php

use App\Filament\Pages\FootballDataCenter;
use App\Jobs\RunFootballImport;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Apis\ApiPriority;
use App\Services\Apis\FootballApiBudget;
use App\Services\Apis\FootballApiBudgetExceeded;
use App\Services\Apis\FootballApiService;
use App\Services\Football\CompetitionConfig;
use App\Services\Football\DataSettings;
use App\Services\Football\FixtureSyncService;
use App\Services\Football\ImportManager;
use App\Services\Football\PrematchSyncService;
use App\Services\League\LeagueService;
use App\Services\MachineLearning\HistoricalDataImporter;
use App\Services\Prediction\AiPublication;
use App\Services\Prediction\ForecastHistory;
use Filament\Facades\Filament;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();
    config(['inertia.ssr.enabled' => false]);
    config(['services.api_football.base_url' => 'https://football.test', 'services.api_football.api_key' => 'test-football-datacenter', 'api-football.competitions' => '39:2026', 'services.api_football.season' => 2026, 'api-football.ml_competitions' => '']);
    Filament::setCurrentPanel('admin');
});
function centerAdmin(): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole(Role::findOrCreate('admin'));

    return $user;
}
function centerMetadata(int $league = 39, int $year = 2026, array $coverage = []): void
{
    app(LeagueService::class)->storeLeagues([['league' => ['id' => $league, 'name' => 'League '.$league, 'type' => 'League'], 'seasons' => [['year' => $year, 'start' => $year.'-01-01', 'current' => true, 'coverage' => $coverage]]]]);
}
function centerOptions(array $active = ['39:2026'], array $history = []): array
{
    return ['active' => $active, 'history' => $history, 'roll' => [], 'limit' => 7500, 'minute' => 60, 'stop' => 25, 'intervals' => [...DataSettings::MINUTES, 'odds' => 0, 'injuries' => 0]];
}
function centerFixture(int $id, int $league = 39, string $status = 'NS'): Fixture
{
    $teams = [];
    foreach ([10, 20] as $n) {
        $teams[] = Team::firstOrCreate(['external_id' => $n], ['name' => 'Team '.$n, 'logo_url' => 'team.svg', 'code' => 'T'.$n]);
    }

    return Fixture::create(['external_id' => $id, 'league_id' => League::where('external_id', $league)->firstOrFail()->id, 'season' => 2026, 'home_team_id' => $teams[0]->id, 'away_team_id' => $teams[1]->id, 'round_name' => 'Round 1', 'match_date' => now('Europe/Brussels')->addHours($status === 'NS' ? 36 : -1), 'status_short' => $status, 'status_long' => $status === 'NS' ? 'Not Started' : 'First Half']);
}
function centerQuota(int $n = 6500): array
{
    return ['x-ratelimit-requests-limit' => '7500', 'x-ratelimit-requests-remaining' => (string) $n, 'X-RateLimit-Limit' => '100', 'X-RateLimit-Remaining' => '99'];
}
function centerObserve(int $n = 6500): void
{
    app(FootballApiBudget::class)->observe(new Illuminate\Http\Client\Response(new Response(200, centerQuota($n))));
}
function centerPayload(int $id, int $league = 39, int $year = 2022): array
{
    return ['fixture' => ['id' => $id, 'date' => $year.'-09-10T12:00:00+00:00', 'timestamp' => strtotime($year.'-09-10T12:00:00+00:00'), 'status' => ['short' => 'FT', 'long' => 'Match Finished'], 'venue' => []],
        'league' => ['id' => $league, 'season' => $year, 'name' => 'League '.$league, 'round' => 'Round 1'], 'teams' => ['home' => ['id' => 10, 'name' => 'Home', 'logo' => 'home.svg'], 'away' => ['id' => 20, 'name' => 'Away', 'logo' => 'away.svg']], 'goals' => ['home' => 2, 'away' => 0], 'score' => ['fulltime' => ['home' => 2, 'away' => 0]], 'statistics' => [], 'events' => [], 'players' => [], 'lineups' => []];
}
test('panel requires role and confirmed two factor authentication on every action', function () {
    $this->get('/control-panel/football-data-center')->assertRedirect();
    $user = User::factory()->create();
    $this->actingAs($user)->get('/control-panel/football-data-center')->assertForbidden();
    $user->assignRole(Role::findOrCreate('admin'));
    expect(FootballDataCenter::canAccess())->toBeFalse();
    $admin = centerAdmin();
    $this->actingAs($admin);
    $screen = Livewire::test(FootballDataCenter::class);
    $admin->removeRole('admin');
    $screen->call('saveConfiguration')->assertForbidden();
    Http::assertNothingSent();
});
test('all data center tabs only read local data and configuration conflicts fail closed', function () {
    centerMetadata();
    centerMetadata(39, 2022);
    $this->actingAs(centerAdmin());
    $this->get('/control-panel/football-data-center')->assertOk();
    $screen = Livewire::test(FootballDataCenter::class)->assertSee('Verzoeklogboek')->assertDontSee('test-football-datacenter');
    foreach (['config', 'imports', 'models', 'audit'] as $tab) {
        $screen->set('tab', $tab)->assertStatus(200);
    }
    $screen->set('tab', 'config')->set('settings', centerOptions(['39:2026'], ['39:2022']))->call('saveConfiguration')->assertHasNoErrors();
    $screen->set('tab', 'imports')->set('pair', '39:2022')->call('dryRun')->assertSet('preview.base', 1)->call('startImport')->assertHasErrors();
    expect(DB::table('football_changes')->count())->toBe(1);
    expect(fn () => DataSettings::save(centerOptions(), 0, auth()->id()))->toThrow(ValidationException::class);
    Http::assertNothingSent();
});
test('explicit empty selection never falls back to environment and automatic rollover is additive', function () {
    $this->travelTo(now()->setDate(2027, 3, 1));
    centerMetadata();
    centerMetadata(39, 2027);
    $id = centerAdmin()->id;
    DataSettings::save([...centerOptions(), 'roll' => ['39:2026']], 0, $id);
    DataSettings::advance();
    DataSettings::advance();
    expect(DataSettings::get()['active'])->toBe(['39:2026', '39:2027']);
    centerFixture(404);
    DataSettings::save(centerOptions([]), 2, $id);
    expect(Fixture::query()->forConfiguredCompetition()->count())->toBe(0);
    Http::assertNothingSent();
});
test('unknown pairs conflicting roles and invalid refresh rates cannot be persisted', function () {
    $id = centerAdmin()->id;
    foreach ([centerOptions(['999:2022']), centerOptions(['39:2026'], ['39:2026']), [...centerOptions(), 'intervals' => [...DataSettings::MINUTES, 'lineups' => 1]], [...centerOptions(), 'limit' => 999]] as $options) {
        expect(fn () => DataSettings::save($options, 0, $id))->toThrow(ValidationException::class);
    }
    expect(DB::table('football_changes')->count())->toBe(0);
});
test('cache loss cannot replenish reservations or bypass provider backoff', function () {
    $b = app(FootballApiBudget::class);
    centerObserve(6000);
    $b->reserve(ApiPriority::Critical, false);
    Cache::flush();
    centerObserve(6400);
    expect($b->effectiveRemaining())->toBe(5999);
    $b->observe(new Illuminate\Http\Client\Response(new Response(429, ['Retry-After' => '182'])));
    Cache::flush();
    expect($b->available())->toBeFalse();
    $this->travel(183)->seconds();
    expect($b->available())->toBeTrue();
});
test('missing quota headers are capped and telemetry excludes secrets and counts retries', function () {
    config(['api-football.quota.unknown_cap' => 2]);
    Http::fakeSequence()->push([], 503)->push(['response' => []]);
    $api = app(FootballApiService::class);
    $api->getCountries();
    $api->getCountries();
    expect(fn () => $api->getLeagues())->toThrow(FootballApiBudgetExceeded::class);
    Http::assertSentCount(2);
    $logs = DB::table('football_requests')->orderBy('id')->get();
    expect($logs->pluck('result')->all())->toBe(['http_error', 'empty', 'cache'])->and($logs->toJson())->not->toContain('test-football-datacenter');
});
test('provider coverage prevents unsupported predictions', function () {
    centerMetadata(39, 2026, ['predictions' => false]);
    centerFixture(123);
    $this->artisan('app:add-predictions')->assertSuccessful();
    Http::assertNothingSent();
});
test('provider snapshots survive updates and exclude post kickoff observations', function () {
    centerMetadata();
    $f = centerFixture(123);
    Http::fakeSequence()->push(['response' => [['predictions' => ['percent' => ['home' => '55%', 'draw' => '25%', 'away' => '20%']]]]])->push(['response' => [['predictions' => ['percent' => ['home' => '50%', 'draw' => '25%', 'away' => '25%']]]]]);
    $sync = app(PrematchSyncService::class);
    $sync->sync('predictions');
    $sync->sync('predictions');
    $this->travel(25)->hours();
    $sync->sync('predictions');
    $rows = DB::table('football_snapshots')->orderBy('id')->get();
    expect($rows)->toHaveCount(2)->and(json_decode($rows[0]->payload, true)['prediction']['percent']['home'])->toBe('55%');
    $this->travel(12)->hours();
    $sync->sync('predictions');
    expect(ForecastHistory::storeProvider($f, $f, now()->toIso8601String(), []))->toBeFalse();
    Http::assertSentCount(2);
});
test('import dry run pause cancellation replay and durable enrichment use only two requests', function () {
    Queue::fake();
    centerMetadata(39, 2022, ['fixtures' => ['statistics_fixtures' => true]]);
    $id = centerAdmin()->id;
    DataSettings::save(centerOptions([], ['39:2022']), 0, $id);
    centerObserve();
    $m = app(ImportManager::class);
    $types = ['results', 'statistics'];
    expect($m->plan('39:2022', $types)['details'])->toBeNull();
    $m->start('39:2022', $types, $id);
    $job = DB::table('football_imports')->first();
    expect(fn () => $m->start('39:2022', $types, $id))->toThrow(ValidationException::class);
    $m->transition($job->id, 'pause', $id);
    app()->call([new RunFootballImport($job->id, 1), 'handle']);
    $m->transition($job->id, 'cancel', $id);
    $m->transition($job->id, 'resume', $id);
    Http::assertNothingSent();
    $row = centerPayload(222);
    Http::fake(['*' => Http::response(['response' => [$row], 'paging' => ['current' => 1, 'total' => 1], 'results' => 1], 200, centerQuota())]);
    app()->call([new RunFootballImport($job->id, 4), 'handle']);
    expect(DB::table('football_imports')->first()->state)->toBe('completed');
    Cache::flush();
    app()->call([new RunFootballImport($job->id, 4), 'handle']);
    expect(DB::table('football_import_details')->count())->toBe(1)->and(DB::table('predictions')->count())->toBe(0);
    Http::assertSentCount(2);
});

test('concurrent match windows compare real mock attempts across five ten and twenty leagues', function (int $count, int $gamesPerLeague) {
    $all = [];
    $active = [];
    for ($n = 1; $n <= $count; $n++) {
        centerMetadata($n);
        $active[] = $n.':2026';
        for ($j = 1; $j <= $gamesPerLeague; $j++) {
            $id = $n * 100 + $j;
            $game = centerFixture($id, $n, '1H');
            $row = centerPayload($id, $n, 2026);
            $row['fixture']['date'] = $game->kickoffAt();
            $row['fixture']['status'] = ['short' => '1H', 'long' => 'First Half'];
            $row['score']['fulltime'] = ['home' => null, 'away' => null];
            $all[$id] = $row;
        }
    }
    Http::fake(function ($request) use ($all) {
        $rows = isset($request['live']) ? $all : array_intersect_key($all, array_flip(explode('-', $request['ids'])));

        return Http::response(['response' => array_values($rows)], 200, centerQuota());
    });
    $api = app(FootballApiService::class);
    foreach (array_chunk(array_keys($all), 20) as $ids) {
        $api->getFixturesByIds($ids);
    }
    $before = (int) ceil(count($all) / 20);
    Http::assertSentCount($before);
    Cache::flush();
    $options = centerOptions($active);
    $options['intervals']['statistics'] = 0;
    DataSettings::save($options, 0, centerAdmin()->id);
    expect(app(FixtureSyncService::class)->run('live'))->toBe(0);
    Http::assertSentCount($before + (int) ($gamesPerLeague > 0));
    if (count($all) > 20) {
        Http::assertSent(fn ($request) => isset($request['live']));
    }
})->with([5, 10, 20])->with([0, 1, 5]);

test('five seasons of ten leagues need fifty season requests and none on rerun', function () {
    config(['football_sync.max_requests_per_minute' => 100]);
    $importer = app(HistoricalDataImporter::class);
    Http::fake(function ($request) {
        $row = centerPayload($request['league'] * 10000 + $request['season'], $request['league'], $request['season']);

        return Http::response(['response' => [$row], 'paging' => ['current' => 1, 'total' => 1], 'results' => 1], 200, centerQuota());
    });
    foreach (range(1, 10) as $id) {
        centerMetadata($id);
    }
    foreach (['imported', 'already_imported'] as $status) {
        Cache::flush();
        foreach (range(1, 10) as $id) {
            foreach (range(2019, 2023) as $season) {
                expect($importer->run(new CompetitionConfig($id, $season))['status'])->toBe($status);
            }
        }
        Http::assertSentCount(50);
    }
});
test('a stopped import resumes from its durable index after cache eviction', function () {
    centerMetadata(39, 2022);
    Http::fake(['*' => Http::response(['response' => [centerPayload(101), centerPayload(102)], 'paging' => ['current' => 1, 'total' => 1], 'results' => 2], 200, centerQuota())]);
    $importer = app(HistoricalDataImporter::class);
    $p = new CompetitionConfig(39, 2022);
    expect($importer->run($p, continue: fn ($index) => $index === 0)['status'])->toBe('paused');
    Cache::flush();
    expect($importer->latest($p)->next_index)->toBe(1)->and($importer->run($p)['status'])->toBe('imported');
    Http::assertSentCount(1);
});
test('the paired report excludes later and rescheduled evidence and measures probabilities', function () {
    centerMetadata();
    $game = centerFixture(333);
    $game->update(['match_date' => now('Europe/Brussels')->addHours(2)]);
    $data = [['predictions' => ['percent' => ['home' => '55%', 'draw' => '25%', 'away' => '20%']]]];
    ForecastHistory::storeProvider($game, $game, now()->toIso8601String(), $data);
    foreach (['ml-v1', 'ensemble-v1'] as $name) {
        expect(ForecastHistory::recordShadow($game, $name, ['home' => 50, 'draw' => 30, 'away' => 20], now()->subMinute()))->toBeTrue();
    }
    expect(fn () => ForecastHistory::recordShadow($game, 'ml-v2', ['home' => 50, 'draw' => 30, 'away' => 20], now()->addMinute()))->toThrow(RuntimeException::class);
    $this->travel(15)->minutes();
    $p = new Prediction(['source' => 'ai', 'fixture_id' => $game->id, 'home_goals' => 2, 'away_goals' => 0, 'home_chance' => 60, 'draw_chance' => 20, 'away_chance' => 20, 'winner_id' => $game->home_team_id, 'advice' => 'home']);
    $proof = ['version' => 1, 'source' => 'local', 'model' => 'poisson-1', 'season' => 2026, 'league_id' => $game->league_id, 'teams' => [$game->home_team_id, $game->away_team_id], 'published_at' => now()->toIso8601String(), 'kickoff' => $game->kickoffAt(), 'content_sha256' => AiPublication::fingerprint($p)];
    $p->ai_publication = [...$proof, 'evidence_sha256' => AiPublication::evidenceHash($proof)];
    $p->save();
    $this->travel(15)->minutes();
    $data[0]['predictions']['percent'] = ['home' => 99, 'draw' => 1, 'away' => 0];
    ForecastHistory::storeProvider($game, $game, now()->toIso8601String(), $data);
    $this->travel(5)->hours();
    $game->update(['status_short' => 'FT', 'fulltime_home_goals' => 2, 'fulltime_away_goals' => 0]);
    $report = app(ForecastHistory::class);
    expect($report->report())->toHaveCount(3);
    $rows = $report->report()['poisson-1 ↔ api-football-v3'];
    expect($rows)->toHaveCount(2)->and($rows[1])->toMatchArray(['n' => 1, 'accuracy' => 1.0, 'brier' => 0.305, 'ece' => 0.45, 'logLoss' => round(-log(.55), 4)]);
    $game->update(['match_date' => now()->subDay()]);
    expect($report->report())->toBe([]);
});

test('quota profiles cap actual provider limits even after cache loss', function (int $limit) {
    DataSettings::save([...centerOptions(), 'limit' => $limit], 0, centerAdmin()->id);
    $b = app(FootballApiBudget::class);
    $b->observe(new Illuminate\Http\Client\Response(new Response(200, ['x-ratelimit-requests-limit' => '150000', 'x-ratelimit-requests-remaining' => '150000'])));
    $b->reserve(ApiPriority::Critical, false);
    Cache::flush();
    expect($b->effectiveRemaining())->toBe($limit - 1);
})->with([100, 7500, 75000, 150000]);

test('disabling market sync does not turn off automatic external forecasts', function () {
    centerMetadata();
    centerFixture(220);
    config(['api-football.market_sync_enabled' => false]);
    Http::fake(['*/predictions*' => Http::response(['response' => []])]);
    $this->artisan('app:add-predictions')->assertSuccessful();
    Http::assertSentCount(1);
    DataSettings::save([...centerOptions(), 'intervals' => [...DataSettings::MINUTES, 'predictions' => 0]], 0, centerAdmin()->id);
    centerFixture(221);
    $this->artisan('app:add-predictions')->assertSuccessful();
    Http::assertSentCount(1);
});

test('unsupported enrichment is skipped and injury summaries have no medical details', function () {
    centerMetadata(39, 2026, ['injuries' => true, 'fixtures' => ['lineups' => false]]);
    $f = centerFixture(234);
    $f->update(['match_date' => now('Europe/Brussels')->addMinutes(30)]);
    DataSettings::save([...centerOptions(), 'intervals' => DataSettings::MINUTES], 0, centerAdmin()->id);
    centerObserve();
    Http::fake(['*/injuries*' => Http::response(['response' => [['team' => ['id' => 10], 'fixture' => ['id' => 234], 'player' => ['reason' => 'private']]]])]);
    $this->artisan('football:sync pre-match')->assertSuccessful();
    $this->artisan('football:maintenance')->assertSuccessful();
    $this->artisan('football:maintenance')->assertSuccessful();
    Http::assertSentCount(1);
    expect(DB::table('football_injuries')->first()->home_count)->toBe(1);
});

test('unknown quota defers historical jobs without traffic and ignores stale workers', function () {
    Queue::fake();
    centerMetadata(39, 2022);
    $admin = centerAdmin();
    DataSettings::save(centerOptions([], ['39:2022']), 0, $admin->id);
    app(ImportManager::class)->start('39:2022', ['results'], $admin->id);
    $id = DB::table('football_imports')->value('id');
    app()->call([new RunFootballImport($id, 1), 'handle']);
    expect(DB::table('football_imports')->value('state'))->toBe('deferred');
    Http::assertNothingSent();
});

test('same-day odds pagination adapts to a more expensive grouped response', function () {
    centerMetadata();
    centerFixture(501);
    centerFixture(502);
    Http::fake(fn ($req) => Http::response(['paging' => ['current' => $req['page'], 'total' => isset($req['league']) ? 3 : 1], 'response' => []]));
    $this->artisan('app:add-odds')->assertSuccessful();
    Http::assertSentCount(3);
    $this->travel(13)->hours();
    $this->artisan('app:add-odds')->assertSuccessful();
    Http::assertSentCount(5);
    Http::assertSent(fn ($req) => isset($req['fixture']));
});

test('a completed base import can be enriched once after cache loss without fetching results again', function () {
    Queue::fake();
    centerMetadata(39, 2022, ['fixtures' => ['statistics_fixtures' => true]]);
    $id = centerAdmin()->id;
    DataSettings::save(centerOptions([], ['39:2022']), 0, $id);
    centerObserve();
    $manager = app(ImportManager::class);
    Http::fake(['*' => Http::response(['response' => [centerPayload(222)], 'paging' => ['current' => 1, 'total' => 1], 'results' => 1], 200, centerQuota())]);
    foreach ([1 => ['results'], 2 => ['results', 'statistics']] as $generation => $types) {
        $manager->start('39:2022', $types, $id);
        $job = DB::table('football_imports')->sole();
        app()->call([new RunFootballImport($job->id, $generation), 'handle']);
        expect(DB::table('football_imports')->sole()->state)->toBe('completed');
        Cache::flush();
    }
    expect(fn () => $manager->start('39:2022', $types, $id))->toThrow(ValidationException::class);
    Http::assertSentCount(2);
});
