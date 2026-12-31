<?php

use App\Models\Reservation;
use App\Models\Unit;
use App\Support\Format;
use App\Support\InstallmentPlan;

/*
 * The month-by-month schedule on the unit page: the reservation, then one
 * row per installment in consecutive relative months, and a total equal to
 * the price. Only for an available unit.
 */

function schedulePage(Unit $unit): string
{
    return test()->get(route('site.unit', ['slug' => $unit->project->slug, 'unit' => $unit->id]))->assertOk()->getContent();
}

/**
 * @return list<array{month: string, concept: string, amount: string}>
 */
function scheduleRows(string $html): array
{
    preg_match_all('/<tr[^>]*data-test="schedule-row"[^>]*>\s*<td[^>]*>(.*?)<\/td>\s*<td[^>]*>\s*(.*?)\s*<\/td>\s*<td[^>]*>(.*?)<\/td>/s', $html, $matches, PREG_SET_ORDER);

    return array_map(fn (array $match): array => [
        'month' => trim(html_entity_decode($match[1])),
        'concept' => trim(html_entity_decode(strip_tags($match[2]))),
        'amount' => trim(html_entity_decode($match[3])),
    ], $matches);
}

it('lists every installment in consecutive months with a total equal to the price', function () {
    $project = catalogProject(['reservation_amount' => 2_000_000, 'down_payment_percent' => 30, 'down_payment_installments' => 6, 'balance_installments' => 36]);
    $unit = Unit::factory()->for($project)->create(['area_m2' => '212.35', 'price_per_m2' => 180_000]);
    $plan = InstallmentPlan::for($unit->price, 2_000_000, 30, 6, 36);

    $html = schedulePage($unit);
    $rows = scheduleRows($html);

    expect($html)
        ->toContain('Ver el cronograma mes a mes')
        ->toContain('Las fechas exactas se fijan al firmar.')
        ->toContain('Al separar')
        ->toMatch('/data-test="schedule-total">\s*'.preg_quote(Format::money($unit->price), '/').'/')
        ->and($rows)->toHaveCount(6 + 36)
        ->and(array_column($rows, 'month'))->toBe(array_map(fn (int $month): string => 'Mes '.$month, range(1, 42)))
        ->and($rows[2]['concept'])->toBe('Cuota inicial 3 de 6')
        ->and($rows[5])->toBe(['month' => 'Mes 6', 'concept' => 'Cuota inicial 6 de 6', 'amount' => Format::money($plan->downPaymentInstallments[5])])
        ->and($rows[6]['concept'])->toBe('Saldo 1 de 36')
        ->and($rows[41])->toBe(['month' => 'Mes 42', 'concept' => 'Saldo 36 de 36', 'amount' => Format::money($plan->balanceInstallments[35])]);
});

it('starts the balance in month 1 when the reservation covers the down payment', function () {
    $project = catalogProject(['reservation_amount' => 30_000_000, 'down_payment_percent' => 20, 'down_payment_installments' => 6, 'balance_installments' => 12]);
    $unit = catalogUnit($project, 100);

    $rows = scheduleRows(schedulePage($unit));

    expect($rows)->toHaveCount(12)
        ->and($rows[0]['month'])->toBe('Mes 1')
        ->and($rows[0]['concept'])->toBe('Saldo 1 de 12')
        ->and(collect($rows)->pluck('concept')->filter(fn (string $concept): bool => str_starts_with($concept, 'Cuota inicial')))->toBeEmpty();
});

it('shows no schedule for a reserved, sold or blocked unit', function (string $state) {
    $project = catalogProject();
    $unit = $state === 'reserved' ? catalogUnit($project, 80) : Unit::factory()->for($project)->{$state}()->create();

    if ($state === 'reserved') {
        Reservation::factory()->for($unit)->create();
    }

    expect(schedulePage($unit))->not->toContain('data-test="payment-schedule"');
})->with(['reserved', 'sold', 'blocked']);
