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
// Keeps the newest update backups and deletes the rest. Not done during an
// update, which should spend its time on the update itself.
Schedule::command('backups:prune')->dailyAt('03:45');

// Chase reminders were only ever run by a separate host cron entry, which the
// switch to a single schedule:run entry left behind, so the setting had done
// nothing since. Hourly in working hours: each chase touches the request, so it
// is not chased again until the configured number of hours has passed.
// Requesters whose request has passed its SLA only because it is waiting on
// approval are told once, so the wait doesn't read as the team sitting on it.
Schedule::command('requests:notify-sla-breach')->hourly()->weekdays()->between('9:00', '17:00')->timezone('Europe/London');

Schedule::command('requests:chase')->hourly()->weekdays()->between('8:00', '18:00')->timezone('Europe/London');

// Site health: hourly in the daytime, every day. The first run each morning
// does the day's full check of every site; later runs re-check only pages that
// failed, so a broken site is confirmed within the hour and clears itself soon
// after it is fixed. Each run stops starting new checks after a few minutes.
// Weekly: shared needs whose wording has started to differ between websites.
Schedule::command('sites:drift-check')->weeklyOn(1, '07:00')->timezone('Europe/London')->withoutOverlapping(30);
Schedule::command('sites:health-check')->hourly()->between('6:00', '18:00')->timezone('Europe/London')->withoutOverlapping(30);
