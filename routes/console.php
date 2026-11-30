<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Host cron runs `php artisan schedule:run` every minute; all recurring jobs
// are defined here rather than as individual host cron tasks.
// Heartbeat so the dashboard can tell whether the host cron is alive.
// Stored as a plain timestamp: cache stores refuse to unserialize
// non-allowlisted objects, so caching a Carbon breaks the read side.
Schedule::call(fn () => Cache::put('scheduler_last_run', now()->timestamp))->everyMinute();

Schedule::command('requests:notify-scheduled-today')->dailyAt('07:00')->timezone('Europe/London');
Schedule::command('uploads:clean')->dailyAt('03:00');
Schedule::command('uploads:purge-completed')->dailyAt('03:30');

// Chase reminders were only ever run by a separate host cron entry, which the
// switch to a single schedule:run entry left behind, so the setting had done
// nothing since. Hourly in working hours: each chase touches the request, so it
// is not chased again until the configured number of hours has passed.
Schedule::command('requests:chase')->hourly()->weekdays()->between('8:00', '18:00')->timezone('Europe/London');
