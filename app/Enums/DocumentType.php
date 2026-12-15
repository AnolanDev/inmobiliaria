<?php

namespace App\Enums;

/**
 * Identity documents accepted for a reservation's client.
 */
enum DocumentType: string
{
    case Cc = 'cc';
    case Ce = 'ce';
    case Nit = 'nit';
    case Passport = 'passport';
    case Ppt = 'ppt';

    public function label(): string
    {
        return match ($this) {
            self::Cc => __('Citizenship card (CC)'),
            self::Ce => __('Foreigner ID card (CE)'),
            self::Nit => __('Tax ID (NIT)'),
            self::Passport => __('Passport'),
            self::Ppt => __('Temporary Protection Permit (PPT)'),
        };
    }

    /**
     * @return array<string, string> value => translated label
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
