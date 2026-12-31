<?php

use App\Models\Fixture;
use App\Models\League;
use App\Models\Scoreboard;
use App\Models\Team;
use App\Models\User;
use App\Services\Prediction\UserPredictionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$sqlite = DB::getDriverName() === 'sqlite';
$dedicated = $sqlite ? preg_match('/^mondialiq_p0_[a-z0-9]+\.sqlite$/D', basename(DB::getDatabaseName()))
    : DB::getDriverName() === 'mysql' && preg_match('/^mondialiq_p0_[a-z0-9]+$/D', DB::selectOne('SELECT DATABASE() AS db')->db);
if (! $app->environment('testing') || ! $dedicated) {
    throw new RuntimeException('Dedicated test database required.');
}

if (($argv[1] ?? null) === 'worker') {
    $fixture = Fixture::findOrFail($argv[2]);
    $deadline = microtime(true) + 20;
    touch($argv[5].'.'.$argv[2]);
    while (! is_file($argv[5])) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Missing barrier signal.');
        }
        usleep(10000);
    }
    try {
        app(UserPredictionService::class)->store($fixture, (int) $argv[3], ['scoreboard_id' => (int) $argv[4], 'outcome' => 'home', 'is_boosted' => true, 'confidence' => 'high']);
        echo 'saved';
    } catch (ValidationException $exception) {
        if (! isset($exception->errors()['is_boosted'])) {
            throw $exception;
        }
        echo 'rejected';
    }
    exit;
}

$user = User::factory()->create();
$private = ($argv[1] ?? null) === 'private';
if ($private) {
    $user->userPreference()->update(['default_prediction_visibility' => 'private']);
}
$board = Scoreboard::create(['name' => 'Concurrent', 'code' => strtoupper(bin2hex(random_bytes(3))), 'is_active' => true, 'scoring_rules' => ['boosted_predictions_enabled' => true, 'boosted_predictions_limit' => 1]]);
$board->users()->attach($user->id);
$id = random_int(10000000, 80000000);
$league = League::create(['external_id' => $id, 'name' => 'Test', 'type' => 'Cup']);
$teams = [];
foreach (['Home', 'Away'] as $name) {
    $teams[] = Team::create(['external_id' => ++$id, 'name' => $name, 'code' => substr($name, 0, 3), 'logo_url' => 'https://example.org/team.png'])->id;
}
$workers = [];
$signal = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mondialiq_p0_'.bin2hex(random_bytes(12));
$fixtures = [];
foreach ([1, 2] as $round) {
    $game = Fixture::create(['external_id' => ++$id, 'league_id' => $league->id, 'season' => 2026, 'home_team_id' => $teams[0], 'away_team_id' => $teams[1],
        'match_date' => now()->addDays($round), 'round_name' => 'Test', 'status_short' => 'NS', 'status_long' => 'Not Started']);
    $fixtures[] = $game->id;
    $workers[] = new Process([PHP_BINARY, __FILE__, 'worker', $game->id, $user->id, $board->id, $signal]);
}
DB::transaction(function () use ($user, $workers, $fixtures, $signal, $sqlite) {
    if (! $sqlite) {
        User::lockForUpdate()->findOrFail($user->id);
    }
    foreach ($workers as $worker) {
        $worker->start();
    }
    $deadline = microtime(true) + 20;
    foreach ($fixtures as $id) {
        while (! is_file($signal.'.'.$id)) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Worker did not reach barrier.');
            }
            usleep(10000);
        }
    }
    touch($signal);
    if (! $sqlite) {
        usleep(200000);
    }
});
$outcomes = [];
foreach ($workers as $worker) {
    if ($worker->wait() !== 0) {
        throw new RuntimeException($worker->getErrorOutput());
    }
    $outcomes[] = trim($worker->getOutput());
}
sort($outcomes);
if ($outcomes !== ['rejected', 'saved'] || $board->usedBoostsFor($user) !== 1 || $user->predictions()->count() !== 1
    || $user->predictions()->sole()->visibility !== ($private ? 'private' : 'public')) {
    throw new RuntimeException('Unexpected concurrent results '.json_encode($outcomes));
}
echo "PASS one boost saved and one rejected\n";
