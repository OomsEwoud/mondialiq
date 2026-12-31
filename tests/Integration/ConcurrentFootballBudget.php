<?php

use App\Services\Apis\ApiPriority;
use App\Services\Apis\FootballApiBudget;
use App\Services\Apis\FootballApiBudgetExceeded;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

Http::preventStrayRequests();
config(['services.api_football.api_key' => $argv[1] ?? 'simulation', 'football_sync.max_requests_per_minute' => 1]);
$budget = app(FootballApiBudget::class);
if (isset($argv[2])) {
    $limit = microtime(true) + 20;
    touch($argv[2].'.'.$argv[3]);
    while (! is_file($argv[2])) {
        if (microtime(true) > $limit) {
            throw new RuntimeException('Timeout.');
        }
        usleep(10000);
    }
    try {
        $budget->reserve(ApiPriority::Critical, false);
        echo 'reserved';
    } catch (FootballApiBudgetExceeded) {
        echo 'deferred';
    }
    exit;
}

$id = bin2hex(random_bytes(10));
$signal = sys_get_temp_dir().DIRECTORY_SEPARATOR.'football-simulation-'.$id;
$workers = [];
foreach ([1, 2] as $i) {
    $worker = new Process([PHP_BINARY, __FILE__, $id, $signal, $i]);
    $worker->start();
    $workers[] = $worker;
}
$limit = microtime(true) + 20;
while (! is_file($signal.'.1') || ! is_file($signal.'.2')) {
    if (microtime(true) > $limit) {
        throw new RuntimeException('Barrier timeout.');
    }
    usleep(10000);
}
touch($signal);
$outcomes = [];
foreach ($workers as $worker) {
    if ($worker->wait() !== 0) {
        throw new RuntimeException('Worker failed.');
    }
    $outcomes[] = trim($worker->getOutput());
}
sort($outcomes);
if ($outcomes !== ['deferred', 'reserved']) {
    throw new RuntimeException('Incorrect reservation results.');
}
echo "PASS one request reserved and one deferred\n";
