<?php

namespace App\Support;

/**
 * Areas typed in the panel or the CSV: square metres with up to two
 * decimals, a comma or a dot as the decimal separator and no thousands
 * separator ("212,35", "212.35", "1250"). "1.234" is refused: it could be
 * 1.234 m² or 1234 m².
 */
final class AreaInput
{
    public const PATTERN = '/^\d{1,8}([.,]\d{1,2})?$/';

    /**
     * The area in hundredths of a square metre, or null when the text is not
     * a valid area.
     */
    public static function parse(?string $value): ?int
    {
        $value = trim((string) $value);

        if (preg_match(self::PATTERN, $value) !== 1) {
            return null;
        }

        [$whole, $decimals] = array_pad(preg_split('/[.,]/', $value) ?: [], 2, '');

        return (int) $whole * 100 + (int) str_pad($decimals, 2, '0');
    }

    /**
     * A stored DECIMAL(12,2) ("212.35") in hundredths: 21235.
     */
    public static function hundredthsFromDecimal(string $decimal): int
    {
        [$whole, $decimals] = array_pad(explode('.', $decimal, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($decimals, 0, 2), 2, '0');
    }

    /**
     * Hundredths as the DECIMAL(12,2) string stored: 21235 → "212.35".
     */
    public static function toDecimal(int $hundredths): string
    {
        return intdiv($hundredths, 100).'.'.str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Hundredths as typed in the panel: 21235 → "212,35", 125000 → "1250".
     */
    public static function format(int $hundredths): string
    {
        $decimals = $hundredths % 100;

        return intdiv($hundredths, 100).($decimals === 0 ? '' : ','.str_pad((string) $decimals, 2, '0', STR_PAD_LEFT));
    }
}
