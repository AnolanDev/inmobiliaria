<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * When a reservation stops holding its unit: the end of the day (23:59:59
 * in Bogotá) of the Bogotá date of the reservation plus the project's
 * reservation days, returned in UTC to be stored.
 */
final class ReservationDeadline
{
    public static function for(DateTimeInterface $reservedAt, int $days): CarbonImmutable
    {
        return CarbonImmutable::instance($reservedAt)
            ->setTimezone(config()->string('app.display_timezone'))
            ->startOfDay()
            ->addDays($days)
            ->setTime(23, 59, 59)
            ->utc();
    }

    /**
     * The Bogotá calendar date of an instant, as Y-m-d.
     */
    public static function localDate(DateTimeInterface $instant): string
    {
        return CarbonImmutable::instance($instant)
            ->setTimezone(config()->string('app.display_timezone'))
            ->toDateString();
    }
}
