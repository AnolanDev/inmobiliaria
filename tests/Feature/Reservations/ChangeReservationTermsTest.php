<?php

use App\Actions\Reservations\ChangeReservationTerms;
use App\Enums\ReservationEventType;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Negotiated terms for a reservation whose copy is $ 120.000.000, $ 5.000.000,
 * 30 %, 6 and 36 installments (ReservationFactory).
 *
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function negotiatedTerms(array $overrides = []): array
{
    return array_merge([
        'agreed_price' => '115.000.000',
        'reservation_amount' => '5.000.000',
        'down_payment_percent' => '20',
        'down_payment_installments' => '6',
        'balance_installments' => '48',
    ], $overrides);
}

function changeTerms(Reservation $reservation, User $actor, array $terms, string $note = 'Descuento aprobado por la gerencia'): void
{
    app(ChangeReservationTerms::class)->handle($reservation, $terms, $note, $actor);
}

/**
 * @return array<string, list<string>>
 */
function termErrors(Closure $action): array
{
    try {
        $action();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('lets an administrator negotiate the terms, with a note, keeping the history', function () {
    $admin = User::factory()->admin()->create();
    $reservation = Reservation::factory()->create();
    $unitPrice = $reservation->unit->price;
    $projectTerms = $reservation->unit->project->only(['reservation_amount', 'down_payment_percent', 'balance_installments']);

    changeTerms($reservation, $admin, negotiatedTerms());

    $change = $reservation->termChanges()->sole();
    $event = $reservation->events()->sole();
    $plan = $reservation->fresh()?->installmentPlan();

    expect($reservation->fresh()?->terms())->toBe([
        'agreed_price' => 115_000_000,
        'reservation_amount' => 5_000_000,
        'down_payment_percent' => 20,
        'down_payment_installments' => 6,
        'balance_installments' => 48,
    ])
        ->and($change->user_id)->toBe($admin->id)
        ->and($change->agreed_price_before)->toBe(120_000_000)
        ->and($change->agreed_price_after)->toBe(115_000_000)
        ->and($change->down_payment_percent_before)->toBe(30)
        ->and($change->down_payment_percent_after)->toBe(20)
        ->and($change->balance_installments_before)->toBe(36)
        ->and($change->balance_installments_after)->toBe(48)
        ->and($change->note)->toBe('Descuento aprobado por la gerencia')
        ->and($event->event)->toBe(ReservationEventType::TermsChanged)
        ->and($event->user_id)->toBe($admin->id)
        ->and($plan?->price)->toBe(115_000_000)
        ->and($plan?->balanceInstallments)->toHaveCount(48)
        ->and($reservation->unit->fresh()?->price)->toBe($unitPrice)
        ->and($reservation->unit->project->fresh()?->only(['reservation_amount', 'down_payment_percent', 'balance_installments']))->toBe($projectTerms);
});

it('locks the unit before the reservation, the order of every other action', function () {
    $reservation = Reservation::factory()->create();
    $locks = [];
    DB::listen(function (QueryExecuted $query) use (&$locks): void {
        if (str_contains($query->sql, 'for update') && preg_match('/from `(\w+)`/', $query->sql, $table) === 1) {
            $locks[] = $table[1];
        }
    });

    changeTerms($reservation, User::factory()->admin()->create(), negotiatedTerms());

    expect(array_slice($locks, 0, 2))->toBe(['units', 'reservations']);
});

it('refuses everyone but administrators, even the owner advisor', function (string $role) {
    $reservation = Reservation::factory()->create();
    $actor = $role === 'owner advisor' ? $reservation->user : User::factory()->{$role}()->create();

    expect(fn () => changeTerms($reservation, $actor, negotiatedTerms()))->toThrow(AuthorizationException::class)
        ->and($reservation->termChanges()->count())->toBe(0);
})->with(['owner advisor', 'advisor', 'editor']);

it('requires a note and a change', function () {
    $admin = User::factory()->admin()->create();
    $reservation = Reservation::factory()->create();

    expect(termErrors(fn () => changeTerms($reservation, $admin, negotiatedTerms(), '   ')))->toHaveKey('note')
        ->and(termErrors(fn () => changeTerms($reservation, $admin, negotiatedTerms([
            'agreed_price' => '120.000.000', 'down_payment_percent' => '30', 'balance_installments' => '36',
        ]))))->toBe(['reservation' => ['Cambie al menos una de las condiciones.']])
        ->and($reservation->termChanges()->count())->toBe(0);
});

it('validates the terms', function (array $overrides, string $field) {
    $reservation = Reservation::factory()->create();

    expect(termErrors(fn () => changeTerms($reservation, User::factory()->admin()->create(), negotiatedTerms($overrides))))->toHaveKey($field)
        ->and($reservation->fresh()?->agreed_price)->toBe(120_000_000);
})->with([
    'price not in pesos' => [['agreed_price' => 'ciento veinte'], 'agreed_price'],
    'price of 0' => [['agreed_price' => '0'], 'agreed_price'],
    'reservation amount equal to the price' => [['reservation_amount' => '115.000.000'], 'reservation_amount'],
    'down payment of 0 %' => [['down_payment_percent' => '0'], 'down_payment_percent'],
    'down payment over 100 %' => [['down_payment_percent' => '101'], 'down_payment_percent'],
    'too many down payment installments' => [['down_payment_installments' => '121'], 'down_payment_installments'],
    'no balance installments' => [['balance_installments' => '0'], 'balance_installments'],
]);

it('changes only a current reservation', function (string $state, string $message) {
    $reservation = Reservation::factory()->{$state}()->create();

    expect(termErrors(fn () => changeTerms($reservation, User::factory()->admin()->create(), negotiatedTerms())))
        ->toBe(['reservation' => [$message]])
        ->and($reservation->termChanges()->count())->toBe(0);
})->with([
    ['released', 'Esta separación ya no está vigente: está liberada.'],
    ['pastDeadline', 'Esta separación ya no está vigente: está vencida.'],
]);
