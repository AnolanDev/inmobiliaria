<?php

namespace App\Enums;

/**
 * The status of an amenity in a project. "Planned" is not built yet: the
 * public site must say so, so it never passes for an existing one, and
 * the catalog filter (E5a) only counts ready and under construction.
 */
enum AmenityStatus: string
{
    case Ready = 'ready';
    case UnderConstruction = 'under_construction';
    case Planned = 'planned';

    public function label(): string
    {
        return match ($this) {
            self::Ready => __('Ready'),
            self::UnderConstruction => __('Under construction'),
            self::Planned => __('Planned (not built yet)'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Ready => 'green',
            self::UnderConstruction => 'amber',
            self::Planned => 'zinc',
        };
    }

    /**
     * Whether it counts for the public catalog filter: it exists or is being built.
     */
    public function countsForFilter(): bool
    {
        return $this !== self::Planned;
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
