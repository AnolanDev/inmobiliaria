<?php

namespace App\Actions\Units;

use App\Models\Project;
use App\Support\AreaInput;
use App\Support\MoneyInput;
use App\Support\UnitPrice;
use InvalidArgumentException;

/**
 * Reads the unit fields typed in the panel or the CSV. Each method returns
 * the value or an error message ready for the person.
 */
final class UnitInput
{
    /** Letters, digits, spaces, dots, dashes and underscores; starts with a letter or digit. */
    public const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,29}$/';

    public const DESCRIPTION_MAX_LENGTH = 2000;

    /**
     * @return array{value: string|null, error: string|null}
     */
    public static function code(?string $input): array
    {
        $code = trim((string) $input);

        return preg_match(self::CODE_PATTERN, $code) === 1
            ? ['value' => $code, 'error' => null]
            : ['value' => null, 'error' => __('Write a code of up to 30 letters, digits, spaces, dots or dashes, for example A-12.')];
    }

    /**
     * @return array{value: int|null, error: string|null} the area in hundredths of m²
     */
    public static function area(?string $input): array
    {
        $hundredths = AreaInput::parse($input);

        if ($hundredths === null) {
            return ['value' => null, 'error' => __('Write the area in m² with up to two decimals and no thousands separator, for example 212,35.')];
        }

        if ($hundredths < UnitPrice::MIN_AREA_HUNDREDTHS || $hundredths > UnitPrice::MAX_AREA_HUNDREDTHS) {
            return ['value' => null, 'error' => __('The area must be between 0,01 and 10.000.000 m².')];
        }

        return ['value' => $hundredths, 'error' => null];
    }

    /**
     * A typed value per m², or the project's reference value when nothing is
     * typed. The value is custom when it differs from the reference.
     *
     * @return array{value: int|null, custom: bool, error: string|null}
     */
    public static function pricePerM2(?string $input, Project $project): array
    {
        $reference = $project->reference_price_per_m2;

        if (trim((string) $input) === '') {
            return $reference === null
                ? ['value' => null, 'custom' => false, 'error' => __('The project has no reference value per m²: write a value for this unit.')]
                : ['value' => $reference, 'custom' => false, 'error' => null];
        }

        $value = MoneyInput::parse(trim((string) $input));

        if ($value === null || $value < UnitPrice::MIN_PRICE_PER_M2 || $value > UnitPrice::MAX_PRICE_PER_M2) {
            return ['value' => null, 'custom' => false, 'error' => __('Write the value per m² in whole pesos, between $ 1.000 and $ 100.000.000.')];
        }

        return ['value' => $value, 'custom' => $value !== $reference, 'error' => null];
    }

    /**
     * The price for a valid area and value, or an error when it rounds to 0.
     *
     * @return array{value: int|null, error: string|null}
     */
    public static function price(int $areaHundredths, int $pricePerM2): array
    {
        try {
            $price = UnitPrice::for($areaHundredths, $pricePerM2);
        } catch (InvalidArgumentException) {
            // Only a reference value written outside the panel can be out of range.
            return ['value' => null, 'error' => __('Write the value per m² in whole pesos, between $ 1.000 and $ 100.000.000.')];
        }

        return $price > 0
            ? ['value' => $price, 'error' => null]
            : ['value' => null, 'error' => __('The price rounds to $ 0. Check the area and the value per m².')];
    }
}
