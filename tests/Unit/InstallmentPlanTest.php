<?php

use App\Support\InstallmentPlan;

/**
 * Reservation plus every installment must add up to the price, exactly.
 */
function planTotal(InstallmentPlan $plan): int
{
    return $plan->reservation + array_sum($plan->downPaymentInstallments) + array_sum($plan->balanceInstallments);
}

it('deducts the reservation from a down payment paid at once', function () {
    $plan = InstallmentPlan::for(100_000_000, 5_000_000, 30, 1, 48);

    expect($plan->downPayment)->toBe(30_000_000)
        ->and($plan->downPaymentInstallments)->toBe([25_000_000])
        ->and($plan->balance)->toBe(70_000_000)
        ->and($plan->balanceInstallments)->toHaveCount(48)
        ->and(planTotal($plan))->toBe(100_000_000);
});

it('splits both stretches and lets the last installment absorb the rounding', function () {
    $plan = InstallmentPlan::for(99_999_999, 1_000_000, 30, 7, 48);

    expect($plan->downPayment)->toBe(30_000_000)
        ->and($plan->downPaymentInstallments)->toBe([...array_fill(0, 6, 4_142_857), 4_142_858])
        ->and($plan->balance)->toBe(69_999_999)
        ->and($plan->balanceInstallments)->toBe([...array_fill(0, 47, 1_458_333), 1_458_348])
        ->and(planTotal($plan))->toBe(99_999_999);
});

it('rounds the down payment up so it never falls short of the percent', function () {
    expect(InstallmentPlan::for(1_000_001, 0, 30, 1, 1)->downPayment)->toBe(300_001)
        ->and(InstallmentPlan::for(1_000_000, 0, 30, 1, 1)->downPayment)->toBe(300_000);
});

it('has no down payment installments when the reservation equals the down payment', function () {
    $plan = InstallmentPlan::for(10_000_000, 2_000_000, 20, 6, 12);

    expect($plan->reservationCoversDownPayment())->toBeTrue()
        ->and($plan->downPaymentInstallments)->toBe([])
        ->and($plan->reservationSurplus())->toBe(0)
        ->and($plan->balance)->toBe(8_000_000)
        ->and(planTotal($plan))->toBe(10_000_000);
});

it('deducts from the balance the part of the reservation beyond the down payment', function () {
    $plan = InstallmentPlan::for(10_000_000, 3_000_000, 20, 6, 12);

    expect($plan->reservationCoversDownPayment())->toBeTrue()
        ->and($plan->reservationSurplus())->toBe(1_000_000)
        ->and($plan->balance)->toBe(7_000_000)
        ->and($plan->balanceInstallments)->toBe([...array_fill(0, 11, 583_333), 583_337])
        ->and(planTotal($plan))->toBe(10_000_000);
});

it('has no balance installments when the down payment is the whole price', function () {
    $plan = InstallmentPlan::for(50_000_000, 5_000_000, 100, 10, 48);

    expect($plan->downPaymentInstallments)->toBe(array_fill(0, 10, 4_500_000))
        ->and($plan->balance)->toBe(0)
        ->and($plan->balanceInstallments)->toBe([])
        ->and(planTotal($plan))->toBe(50_000_000);
});

it('always adds up to the price exactly', function (int $price, int $reservation, int $percent, int $downPaymentCount, int $balanceCount) {
    expect(planTotal(InstallmentPlan::for($price, $reservation, $percent, $downPaymentCount, $balanceCount)))->toBe($price);
})->with([
    [87_654_321, 3_333_333, 20, 11, 59],
    [3_000_000_000, 10_000_000, 30, 12, 360],
    [999_999_999_999, 0, 1, 120, 360],
    [7, 0, 50, 3, 5],
    [123_456_789, 123_456_788, 100, 1, 1],
]);

it('gives each stretch its share of the price for the proportion bar', function (array $terms, array $shares) {
    expect(InstallmentPlan::for(...$terms)->shares())->toBe($shares);
})->with([
    'exact division' => [[100_000_000, 5_000_000, 30, 1, 48], ['reservation' => 500, 'downPayment' => 2_500, 'balance' => 7_000]],
    'the missing hundredth goes to the largest remainder' => [[99_999_999, 1_000_000, 30, 7, 48], ['reservation' => 100, 'downPayment' => 2_900, 'balance' => 7_000]],
    'equal remainders: the earlier stretch first' => [[3, 1, 34, 1, 1], ['reservation' => 3_334, 'downPayment' => 3_333, 'balance' => 3_333]],
    'the reservation covers the down payment' => [[10_000_000, 3_000_000, 20, 6, 12], ['reservation' => 3_000, 'downPayment' => 0, 'balance' => 7_000]],
    'no balance' => [[50_000_000, 5_000_000, 100, 10, 48], ['reservation' => 1_000, 'downPayment' => 9_000, 'balance' => 0]],
]);

it('always adds the shares up to 100 %', function (int $price, int $reservation, int $percent, int $downPaymentCount, int $balanceCount) {
    expect(array_sum(InstallmentPlan::for($price, $reservation, $percent, $downPaymentCount, $balanceCount)->shares()))->toBe(10_000);
})->with([
    [87_654_321, 3_333_333, 20, 11, 59],
    [3_000_000_000, 10_000_000, 30, 12, 360],
    [999_999_999_999_999, 1, 1, 120, 360],
    [7, 0, 50, 3, 5],
    [123_456_789, 123_456_788, 100, 1, 1],
]);

it('starts the balance the month after the last down payment installment', function () {
    expect(InstallmentPlan::for(1_200, 0, 50, 2, 3)->schedule())->toBe([
        ['month' => 1, 'stretch' => 'down_payment', 'amount' => 300],
        ['month' => 2, 'stretch' => 'down_payment', 'amount' => 300],
        ['month' => 3, 'stretch' => 'balance', 'amount' => 200],
        ['month' => 4, 'stretch' => 'balance', 'amount' => 200],
        ['month' => 5, 'stretch' => 'balance', 'amount' => 200],
    ])->and(InstallmentPlan::for(1_200, 700, 50, 2, 2)->schedule())->toBe([
        ['month' => 1, 'stretch' => 'balance', 'amount' => 250],
        ['month' => 2, 'stretch' => 'balance', 'amount' => 250],
    ]);
});

it('rejects terms out of range', function (int $price, int $reservation, int $percent, int $downPaymentCount, int $balanceCount) {
    expect(fn () => InstallmentPlan::for($price, $reservation, $percent, $downPaymentCount, $balanceCount))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'no down payment' => [100_000_000, 5_000_000, 0, 6, 48],
    'down payment over 100 %' => [100_000_000, 5_000_000, 101, 6, 48],
    'no down payment installments' => [100_000_000, 5_000_000, 30, 0, 48],
    'no balance installments' => [100_000_000, 5_000_000, 30, 6, 0],
    'reservation equal to the price' => [5_000_000, 5_000_000, 30, 6, 48],
    'reservation above the price' => [5_000_000, 6_000_000, 30, 6, 48],
    'negative reservation' => [100_000_000, -1, 30, 6, 48],
]);
