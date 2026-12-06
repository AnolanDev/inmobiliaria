<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * The stored status of a unit. "Reserved" is not one of them: it is
 * computed from the current reservations (E4a).
 */
enum UnitStatus: string
{
    case Available = 'available';
    case Blocked = 'blocked';
    case Sold = 'sold';

    public function label(): string
    {
        return match ($this) {
            self::Available => __('Available'),
            self::Blocked => __('Blocked'),
            self::Sold => __('Sold'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Available => 'green',
            self::Blocked => 'amber',
            self::Sold => 'zinc',
        };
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

    /**
     * The statuses a unit may be created with (form or CSV): "disponible",
     * "bloqueado"/"bloqueada" or the stored value, without regard to case or
     * accents. A unit is never created already sold.
     */
    public static function initialFromInput(string $input): ?self
    {
        return match (Str::lower(Str::ascii(trim($input)))) {
            'available', 'disponible' => self::Available,
            'blocked', 'bloqueado', 'bloqueada' => self::Blocked,
            default => null,
        };
    }
}
