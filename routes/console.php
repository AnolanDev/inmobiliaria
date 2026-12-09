<?php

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
