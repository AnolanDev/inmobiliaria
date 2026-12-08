<?php

namespace App\Enums;

/**
 * The stored status of a reservation. An active one whose deadline passed
 * is no longer current (Reservation::current()) even before the scheduled
 * expiry (reservations:expire) marks it expired; Reservation::displayStatus()
 * shows it as expired.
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

    public function color(): string
    {
        return match ($this) {
            self::Active => 'sky',
            self::Released => 'zinc',
            self::Expired => 'amber',
            self::Converted => 'green',
        };
    }
}
