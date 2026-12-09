<?php

use App\Support\Format;
use Carbon\CarbonImmutable;

it('shows a UTC instant in Bogotá time', function () {
    $instant = CarbonImmutable::parse('2026-06-15 17:30:00', 'UTC');

    expect(Format::dateTime($instant))->toBe('15/06/2026 12:30 p. m.')
        ->and($instant->getTimezone()->getName())->toBe('UTC');
});

it('shows the Bogotá calendar day near midnight UTC', function () {
    expect(Format::date(CarbonImmutable::parse('2026-06-15 03:00:00', 'UTC')))->toBe('14/06/2026');
});

it('shows nothing for a missing date', function () {
    expect(Format::dateTime(null))->toBe('')
        ->and(Format::date(null))->toBe('');
});

it('formats whole pesos with dot thousands separators', function (int $pesos, string $expected) {
    expect(Format::money($pesos))->toBe($expected);
})->with([
    [0, '$ 0'],
    [999, '$ 999'],
    [1250000, '$ 1.250.000'],
    [3000000000, '$ 3.000.000.000'],
    [-15000, '-$ 15.000'],
]);

it('reads a run of installments, naming the last one only when it differs', function (array $installments, string $expected) {
    expect(Format::installments($installments))->toBe($expected);
})->with([
    'all equal' => [[2000000, 2000000, 2000000], '3 × $ 2.000.000'],
    'a single one' => [[4500000], '1 × $ 4.500.000'],
    'the last absorbs the remainder' => [[1458333, 1458333, 1458349], '2 × $ 1.458.333 y la última de $ 1.458.349'],
    'none' => [[], ''],
]);

it('writes a travel time in hours and minutes', function (int $minutes, string $expected) {
    expect(Format::duration($minutes))->toBe($expected);
})->with([
    [45, '45 min'],
    [60, '1 h'],
    [90, '1 h 30 min'],
    [1440, '24 h'],
]);

it('writes the lot sizes of the units for sale', function (?string $smallest, ?string $largest, bool $onlyLots, string $expected) {
    expect(Format::lotSizes($smallest, $largest, $onlyLots))->toBe($expected);
})->with([
    'only lots' => ['250.00', '1200.50', true, 'Lotes de 250 a 1.200,5 m²'],
    'lots and houses' => ['250.00', '1200.00', false, 'De 250 a 1.200 m²'],
    'one size of lots' => ['500.00', '500.00', true, 'Lotes de 500 m²'],
    'one size, not only lots' => ['500.00', '500.00', false, '500 m²'],
    'nothing for sale' => [null, null, true, ''],
]);
