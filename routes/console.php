<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly database backup (database, student photos, and .env).
// Requires the scheduler to be running: php artisan schedule:work
// or a Windows Task Scheduler entry that runs "php artisan schedule:run" every minute.
Schedule::command('backup:run')
    ->dailyAt('23:00')
    ->withoutOverlapping();

// Auto-timeout students who timed in but forgot to time out.
// Runs at 10:00 PM (school closing time). Requires the scheduler to be running.
Schedule::command('entry-logs:auto-timeout --time=22:00:00')
    ->dailyAt('22:00')
    ->withoutOverlapping();
