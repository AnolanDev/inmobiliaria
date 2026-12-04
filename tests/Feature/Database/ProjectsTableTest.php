<?php

use App\Models\Municipality;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The CHECK constraints protect the projects table even from writes that
 * skip the application (imports, phpMyAdmin).
 */

/**
 * @param  array<string, mixed>  $overrides
 */
function insertProjectRow(array $overrides = []): void
{
    DB::table('projects')->insert(array_merge([
        'name' => 'Parcelación de Prueba',
        'slug' => 'parcelacion-de-prueba-'.fake()->unique()->numberBetween(1, 99999),
        'municipality_id' => Municipality::factory()->create()->id,
        'zone' => 'rural',
        'reservation_amount' => 2_000_000,
        'min_down_payment_percent' => 20,
        'max_down_payment_installments' => 6,
        'max_balance_installments' => 24,
        'reservation_days' => 8,
        'published_at' => now(),
    ], $overrides));
}

it('accepts a complete published project and an empty draft', function () {
    insertProjectRow();
    insertProjectRow([
        'municipality_id' => null,
        'zone' => null,
        'reservation_amount' => null,
        'min_down_payment_percent' => null,
        'max_down_payment_installments' => null,
        'max_balance_installments' => null,
        'published_at' => null,
    ]);

    expect(DB::table('projects')->count())->toBe(2);
});

it('rejects invalid rows', function (array $overrides) {
    expect(fn () => insertProjectRow($overrides))->toThrow(QueryException::class);
})->with([
    'slug with only digits' => [['slug' => '12345']],
    'unknown zone' => [['zone' => 'beach']],
    'down payment over 100 %' => [['min_down_payment_percent' => 101]],
    'no down payment installments' => [['max_down_payment_installments' => 0]],
    'no balance installments' => [['max_balance_installments' => 0]],
    'no days to pay the reservation' => [['reservation_days' => 0]],
    'published without municipality' => [['municipality_id' => null]],
    'published without zone' => [['zone' => null]],
    'published without reservation amount' => [['reservation_amount' => null]],
    'published without minimum down payment' => [['min_down_payment_percent' => null]],
    'published without down payment installments' => [['max_down_payment_installments' => null]],
    'published without balance installments' => [['max_balance_installments' => null]],
]);

it('rejects a repeated slug', function () {
    insertProjectRow(['slug' => 'mismo-slug']);

    expect(fn () => insertProjectRow(['slug' => 'mismo-slug']))->toThrow(QueryException::class);
});
