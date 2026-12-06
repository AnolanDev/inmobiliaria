<?php

namespace App\Support;

/**
 * Colombian phone numbers, stored as +57 and ten digits. Since 2021 every
 * number has ten digits: mobiles start with 3 and landlines with 60 and the
 * area digit (601 Bogotá, 604 Antioquia…). The advisors table CHECKs accept
 * the same forms.
 */
final class ColombianPhone
{
    private const MOBILE = '/^3\d{9}$/';

    private const LANDLINE = '/^60[1-8]\d{7}$/';

    /**
     * "+57 300 123 4567", "3001234567", "(601) 234-5678", "57 3001234567"…
     * as "+573001234567", or null when it is not a valid number of the kind
     * asked for.
     */
    public static function normalize(string $input, bool $mobileOnly = false): ?string
    {
        $trimmed = trim($input);

        if (preg_match('/^\+?[\d\s().-]+$/', $trimmed) !== 1) {
            return null;
        }

        $digits = (string) preg_replace('/\D/', '', $trimmed);

        if (strlen($digits) === 12 && str_starts_with($digits, '57')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($trimmed, '+')) {
            return null;
        }

        $valid = preg_match(self::MOBILE, $digits) === 1
            || (! $mobileOnly && preg_match(self::LANDLINE, $digits) === 1);

        return $valid ? '+57'.$digits : null;
    }

    /**
     * "+573001234567" → "+57 300 123 4567".
     */
    public static function format(string $stored): string
    {
        if (preg_match('/^\+57(\d{3})(\d{3})(\d{4})$/', $stored, $matches) !== 1) {
            return $stored;
        }

        return '+57 '.$matches[1].' '.$matches[2].' '.$matches[3];
    }
}
