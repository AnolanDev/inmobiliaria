<?php

namespace App\Enums;

/**
 * Public filter "zona". The previous website's "campestre" maps to Rural.
 */
enum Zone: string
{
    case Rural = 'rural';
    case Urban = 'urban';
    case Tourist = 'tourist';

    public function label(): string
    {
        return match ($this) {
            self::Rural => __('Rural'),
            self::Urban => __('Urban'),
            self::Tourist => __('Tourist'),
        };
    }

    /**
     * @return array<string, string> zone value => translated label
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $zone) {
            $options[$zone->value] = $zone->label();
        }

        return $options;
    }
}
