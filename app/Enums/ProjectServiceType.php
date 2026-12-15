<?php

namespace App\Enums;

/**
 * Services and infrastructure of a project, a fixed list apart from the
 * amenities. The public site shows them in this order. Icons are Lucide
 * icons already imported for the amenities (resources/views/flux/icon).
 */
enum ProjectServiceType: string
{
    case Water = 'water';
    case Electricity = 'electricity';
    case InternalRoads = 'internal_roads';
    case Sanitation = 'sanitation';
    case Internet = 'internet';
    case Gas = 'gas';

    public function label(): string
    {
        return match ($this) {
            self::Water => __('Water'),
            self::Electricity => __('Electricity'),
            self::InternalRoads => __('Internal roads'),
            self::Sanitation => __('Sanitation'),
            self::Internet => __('Internet'),
            self::Gas => __('Gas'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Water => 'droplet',
            self::Electricity => 'zap',
            self::InternalRoads => 'route',
            self::Sanitation => 'waves-horizontal',
            self::Internet => 'wifi-high',
            self::Gas => 'flame-kindling',
        };
    }
}
