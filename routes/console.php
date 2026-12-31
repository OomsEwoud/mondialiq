<?php

use App\Services\Football\DataSettings;
use Illuminate\Support\Facades\Schedule;

Schedule::command('football:sync fixtures')->dailyAt('00:05')->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('football:sync reference-data')->hourlyAt(10)->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('football:sync live')->everyMinute()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('football:sync pre-match')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('football:sync post-match')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('football:sync standings')->hourly()->withoutOverlapping()->onOneServer()->runInBackground();

Schedule::command('app:add-predictions')->cron('10,25,40,55 * * * *')->withoutOverlapping(55)->onOneServer()->runInBackground();
Schedule::command('football:maintenance')->hourlyAt(25)->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('app:add-odds')->everySixHours()->when(fn () => config('api-football.market_sync_enabled') || ! empty(DataSettings::get()['intervals']['odds']))->withoutOverlapping()->onOneServer()->runInBackground();

Schedule::command('predictions:publish-local')->everyFifteenMinutes()->withoutOverlapping(30)->onOneServer()->runInBackground();
Schedule::command('predictions:validate')->everyFourHours()->withoutOverlapping()->onOneServer();
