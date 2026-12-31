<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Proof that the hosting's cron runs `schedule:run`: a task scheduled every
 * minute (routes/console.php) records when it last ran, and app:doctor
 * fails when that is too old. It runs in the scheduler's own process
 * (Schedule::call), so it works even where proc_open is disabled; the
 * commands of the schedule need proc_open, and app:doctor checks that apart.
 */
class SchedulerHeartbeat
{
    public const CACHE_KEY = 'scheduler:heartbeat';

    public static function beat(): void
    {
        Cache::forever(self::CACHE_KEY, now()->getTimestamp());
    }

    public static function last(): ?CarbonImmutable
    {
        $timestamp = Cache::get(self::CACHE_KEY);

        return is_int($timestamp) ? CarbonImmutable::createFromTimestampUTC($timestamp) : null;
    }
}
