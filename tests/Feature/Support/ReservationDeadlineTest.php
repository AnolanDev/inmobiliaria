<?php

use App\Support\ReservationDeadline;
use Carbon\CarbonImmutable;

it('ends at 23:59:59 in Bogotá of the reservation day plus the days, in UTC', function (string $reservedAt, int $days, string $expected) {
    expect(ReservationDeadline::for(CarbonImmutable::parse($reservedAt), $days)->format('Y-m-d H:i:s e'))->toBe($expected);
})->with([
    'morning' => ['2026-06-15 15:00:00 UTC', 8, '2026-06-24 04:59:59 UTC'],
    'evening in Bogotá, next day in UTC' => ['2026-06-16 04:59:59 UTC', 8, '2026-06-24 04:59:59 UTC'],
    'first second of the next Bogotá day' => ['2026-06-16 05:00:00 UTC', 8, '2026-06-25 04:59:59 UTC'],
    'across a month' => ['2026-01-28 12:00:00 UTC', 8, '2026-02-06 04:59:59 UTC'],
]);

it('gives the Bogotá calendar date of an instant', function () {
    expect(ReservationDeadline::localDate(CarbonImmutable::parse('2026-06-16 03:00:00 UTC')))->toBe('2026-06-15');
});
