<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * A unit's price: area × value per m², rounded to the nearest thousand
 * pesos (500 rounds up). Integers only: the area comes in hundredths of a
 * square metre, so 212,35 m² × $ 350.000 is 21235 × 350000 / 100 =
 * 74.322.500, which rounds to 74.323.000. The units table CHECK computes the
 * same with MariaDB's exact DECIMAL arithmetic.
 */
final class UnitPrice
{
    /** 0,01 m². */
    public const MIN_AREA_HUNDREDTHS = 1;

    /** 10.000.000 m² (1.000 hectares). */
    public const MAX_AREA_HUNDREDTHS = 1_000_000_000;

    public const MIN_PRICE_PER_M2 = 1_000;

    public const MAX_PRICE_PER_M2 = 100_000_000;

    /**
     * @throws InvalidArgumentException when the area or the value per m² is out of range
     */
    public static function for(int $areaHundredths, int $pricePerM2): int
    {
        if ($areaHundredths < self::MIN_AREA_HUNDREDTHS || $areaHundredths > self::MAX_AREA_HUNDREDTHS) {
            throw new InvalidArgumentException('Area out of range.');
        }

        if ($pricePerM2 < self::MIN_PRICE_PER_M2 || $pricePerM2 > self::MAX_PRICE_PER_M2) {
            throw new InvalidArgumentException('Value per m² out of range.');
        }

        // At most 10^9 × 10^8 = 10^17: well inside a 64-bit integer.
        return intdiv($areaHundredths * $pricePerM2 + 50_000, 100_000) * 1_000;
    }
}
