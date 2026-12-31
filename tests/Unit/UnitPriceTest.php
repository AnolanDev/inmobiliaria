<?php

use App\Support\AreaInput;
use App\Support\UnitPrice;

it('multiplies the area by the value per m² and rounds to the nearest thousand', function (string $area, int $pricePerM2, int $price) {
    expect(UnitPrice::for((int) AreaInput::parse($area), $pricePerM2))->toBe($price);
})->with([
    'the plan example: 74.322.500' => ['212,35', 350_000, 74_323_000],
    'exactly 500 rounds up' => ['0,5', 1_000, 1_000],
    'exactly 1.500 rounds up' => ['1,5', 1_000, 2_000],
    'just below 500 rounds down' => ['1234,49', 1_000, 1_234_000],
    'just above 500 rounds up' => ['1234,51', 1_000, 1_235_000],
    'already a thousand' => ['180', 350_000, 63_000_000],
    'smallest area rounds to 0' => ['0,01', 1_000, 0],
    'largest area and value' => ['10000000', 100_000_000, 1_000_000_000_000_000],
]);

it('refuses an area or a value out of range', function (int $areaHundredths, int $pricePerM2) {
    expect(fn () => UnitPrice::for($areaHundredths, $pricePerM2))->toThrow(InvalidArgumentException::class);
})->with([
    'no area' => [0, 350_000],
    'area over 10.000.000 m²' => [UnitPrice::MAX_AREA_HUNDREDTHS + 1, 350_000],
    'value under $ 1.000' => [21_235, 999],
    'value over $ 100.000.000' => [21_235, UnitPrice::MAX_PRICE_PER_M2 + 1],
]);

it('reads areas with a decimal comma or dot and no thousands separator', function (string $input, ?int $hundredths) {
    expect(AreaInput::parse($input))->toBe($hundredths);
})->with([
    'comma' => ['212,35', 21_235],
    'dot' => ['212.35', 21_235],
    'one decimal' => ['96,5', 9_650],
    'whole' => ['180', 18_000],
    'spaces around' => [' 180 ', 18_000],
    'three decimals' => ['212,355', null],
    'thousands dot and decimals' => ['1.250,50', null],
    'negative' => ['-5', null],
    'letters' => ['doce', null],
    'empty' => ['', null],
]);

it('writes areas for the database and for people', function () {
    expect(AreaInput::toDecimal(21_235))->toBe('212.35')
        ->and(AreaInput::toDecimal(9_650))->toBe('96.50')
        ->and(AreaInput::hundredthsFromDecimal('212.35'))->toBe(21_235)
        ->and(AreaInput::format(21_235))->toBe('212,35')
        ->and(AreaInput::format(125_000))->toBe('1250')
        ->and(AreaInput::format(9_650))->toBe('96,50');
});
