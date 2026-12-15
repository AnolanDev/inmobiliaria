<?php

namespace App\Support;

/**
 * Amounts typed in the panel: whole COP, with or without thousands dots
 * ("5.000.000" or "5000000"), up to 999.999.999.999 (fits BIGINT UNSIGNED).
 */
final class MoneyInput
{
    public const PATTERN = '/^(\d{1,3}(\.\d{3}){0,3}|\d{1,12})$/';

    /**
     * The amount in pesos, or null when the text is not a valid amount.
     */
    public static function parse(?string $value): ?int
    {
        if ($value === null || preg_match(self::PATTERN, $value) !== 1) {
            return null;
        }

        return (int) str_replace('.', '', $value);
    }

    /**
     * Pesos as typed in the panel: 5000000 → "5.000.000".
     */
    public static function format(int $pesos): string
    {
        return number_format($pesos, 0, ',', '.');
    }
}
