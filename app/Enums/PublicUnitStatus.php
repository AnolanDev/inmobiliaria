<?php

namespace App\Enums;

/**
 * A unit's status as the public site shows it: "reserved" comes from a
 * current reservation, never from units.status. Sold and not available
 * units show no price and no plan.
 */
enum PublicUnitStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Unavailable = 'unavailable';

    public static function of(UnitStatus $status, bool $hasCurrentReservation): self
    {
        return match ($status) {
            UnitStatus::Available => $hasCurrentReservation ? self::Reserved : self::Available,
            UnitStatus::Sold => self::Sold,
            UnitStatus::Blocked => self::Unavailable,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Available => __('Status: available'),
            self::Reserved => __('Status: reserved'),
            self::Sold => __('Status: sold'),
            self::Unavailable => __('Status: not available'),
        };
    }

    public function showsPrice(): bool
    {
        return $this === self::Available || $this === self::Reserved;
    }

    /**
     * @return array<string, string> value => translated label
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
