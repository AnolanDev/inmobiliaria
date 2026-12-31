<?php

namespace App\Enums;

/**
 * What happened to a reservation, in its append-only history. E4a writes
 * Created, Expired and TermsChanged; E4b adds the rest.
 */
enum ReservationEventType: string
{
    case Created = 'created';
    case Expired = 'expired';
    case Released = 'released';
    case Extended = 'extended';
    case Converted = 'converted';
    case TermsChanged = 'terms_changed';

    public function label(): string
    {
        return match ($this) {
            self::Created => __('Reservation registered'),
            self::Expired => __('Expired'),
            self::Released => __('Released'),
            self::Extended => __('Extended'),
            self::Converted => __('Converted into a sale'),
            self::TermsChanged => __('Terms changed'),
        };
    }
}
