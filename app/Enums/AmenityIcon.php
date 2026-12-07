<?php

namespace App\Enums;

/**
 * The curated icons an administrator may choose for an amenity. Each one
 * is a Lucide icon (ISC license, resources/views/flux/icon/LICENSE-lucide.txt)
 * imported with `php artisan flux:icon {name}`; a test checks that every
 * case has its file. Names that Flux already ships as Heroicons (sun, wifi,
 * shield-check…) are avoided: importing them would replace those icons in
 * the whole panel.
 */
enum AmenityIcon: string
{
    case WavesLadder = 'waves-ladder';
    case FlameKindling = 'flame-kindling';
    case ToyBrick = 'toy-brick';
    case Dumbbell = 'dumbbell';
    case PawPrint = 'paw-print';
    case Trees = 'trees';
    case Fish = 'fish';
    case Volleyball = 'volleyball';
    case PartyPopper = 'party-popper';
    case WavesHorizontal = 'waves-horizontal';
    case Route = 'route';
    case Droplet = 'droplet';
    case Zap = 'zap';
    case ShieldUser = 'shield-user';
    case Footprints = 'footprints';
    case Tent = 'tent';
    case Car = 'car';
    case WifiHigh = 'wifi-high';
    case Mountain = 'mountain';
    case SunMedium = 'sun-medium';
    case Store = 'store';
    case TreePalm = 'tree-palm';

    public function label(): string
    {
        return match ($this) {
            self::WavesLadder => __('Pool'),
            self::FlameKindling => __('Fire'),
            self::ToyBrick => __('Toy'),
            self::Dumbbell => __('Dumbbell'),
            self::PawPrint => __('Paw print'),
            self::Trees => __('Trees'),
            self::Fish => __('Fish'),
            self::Volleyball => __('Ball'),
            self::PartyPopper => __('Party'),
            self::WavesHorizontal => __('Waves'),
            self::Route => __('Road'),
            self::Droplet => __('Water drop'),
            self::Zap => __('Electricity'),
            self::ShieldUser => __('Security guard'),
            self::Footprints => __('Footprints'),
            self::Tent => __('Tent'),
            self::Car => __('Car'),
            self::WifiHigh => __('Internet'),
            self::Mountain => __('Mountain'),
            self::SunMedium => __('Sun'),
            self::Store => __('Shop'),
            self::TreePalm => __('Palm tree'),
        };
    }
}
