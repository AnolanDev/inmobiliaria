<?php

namespace App\Enums;

/**
 * The stored status of a reservation. An active one whose deadline passed
 * is no longer current (Reservation::current()) even before the scheduled
 * expiry (E4b) marks it expired.
 */
enum ReservationStatus: string
{
    case Active = 'active';
    case Released = 'released';
    case Expired = 'expired';
    case Converted = 'converted';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active reservation'),
            self::Released => __('Released'),
            self::Expired => __('Expired'),
            self::Converted => __('Converted into a sale'),
        };
    }
}
