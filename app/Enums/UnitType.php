<?php

namespace App\Enums;

use Illuminate\Support\Str;

enum UnitType: string
{
    case Lot = 'lot';
    case House = 'house';
    case Apartment = 'apartment';

    public function label(): string
    {
        return match ($this) {
            self::Lot => __('Lot'),
            self::House => __('House'),
            self::Apartment => __('Apartment'),
        };
    }

    /**
     * @return array<string, string> value => translated label
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }

    /**
     * What a person writes in the CSV: "lote", "Casa", "APARTAMENTO",
     * "apto" or the stored value ("lot"), without regard to case or accents.
     */
    public static function fromInput(string $input): ?self
    {
        return match (Str::lower(Str::ascii(trim($input)))) {
            'lot', 'lote' => self::Lot,
            'house', 'casa' => self::House,
            'apartment', 'apartamento', 'apto' => self::Apartment,
            default => null,
        };
    }
}
