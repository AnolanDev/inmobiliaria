<?php

use App\Support\SchedulerHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Production runs `schedule:run` every minute from cPanel's cron, with the
 * console PHP (/opt/alt/php83/usr/bin/php). schedule:run works in UTC, so
 * business times carry the Bogotá timezone.
 *
 * First, the heartbeat app:doctor reads to know the cron runs: before the
 * other tasks, so a long queue run never delays it, and in this process, so
 * it needs no proc_open.
 */
Schedule::call(fn () => SchedulerHeartbeat::beat())
    ->everyMinute()
    ->name('scheduler-heartbeat');

/*
 * Reservations expire at the end of their day in Bogotá: the daily run
 * marks them right after midnight, and the hourly sweep covers a day the
 * daily run failed. Availability never waits for either (Reservation::current()).
 */
Schedule::command('reservations:expire')
    ->dailyAt('00:05')
    ->timezone(config()->string('app.display_timezone'))
    ->withoutOverlapping();

Schedule::command('reservations:expire')
    ->hourly()
    ->withoutOverlapping();

/*
 * Visit requests are kept two years from their last movement
 * (config/leads.php); the privacy policy says so.
 */
Schedule::command('leads:purge')
    ->dailyAt('03:00')
    ->timezone(config()->string('app.display_timezone'))
    ->withoutOverlapping();

/*
 * The queue (e-mails: invitations, visit requests), without a permanent
 * worker: a short worker every minute that stops when the queue is empty
 * or after 50 seconds, so it never overlaps the next run. Its lock lasts 5
 * minutes: if the hosting kills a run, the e-mails resume soon after.
 */
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);
