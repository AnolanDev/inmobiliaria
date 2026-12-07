<?php

use App\Actions\Reservations\ReserveUnit;
use App\Enums\DocumentType;
use App\Enums\ReservationEventType;
use App\Enums\ReservationStatus;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An available unit of $ 120.000.000 (400 m² × $ 300.000) in a project with
 * complete sale terms: reservation $ 5.000.000, 30 %, 6 and 36 installments,
 * reservations of 8 days.
 *
 * @param  array<string, mixed>  $projectOverrides
 */
function reservableUnit(array $projectOverrides = []): Unit
{
    $project = Project::factory()->create(array_merge([
        'reservation_amount' => 5_000_000,
        'down_payment_percent' => 30,
        'down_payment_installments' => 6,
        'balance_installments' => 36,
        'reservation_days' => 8,
    ], $projectOverrides));

    return Unit::factory()->for($project)->create(['area_m2' => '400.00', 'price_per_m2' => 300_000]);
}

/**
 * An invented client whose payment was received today.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function reservationInput(array $overrides = []): array
{
    return array_merge([
        'client_name' => 'Cliente Inventado',
        'client_document_type' => 'cc',
        'client_document_number' => '1.020.304',
        'client_phone' => '300 111 2233',
        'client_email' => '',
        'client_consent' => true,
        'amount_received' => '5.000.000',
        'received_on' => now()->setTimezone('America/Bogota')->toDateString(),
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function reserve(Unit $unit, User $actor, array $overrides = []): Reservation
{
    return app(ReserveUnit::class)->handle($unit, reservationInput($overrides), $actor);
}

/**
 * The first message of a validation failure, or null if $action passes.
 */
function reservationError(Closure $action, string $key = 'unit'): ?string
{
    try {
        $action();
    } catch (ValidationException $exception) {
        return $exception->errors()[$key][0] ?? null;
    }

    return null;
}

it('reserves an available unit with a copy of the terms and its event', function (string $role) {
    $actor = User::factory()->{$role}()->create();
    $unit = reservableUnit();

    $reservation = reserve($unit, $actor);
    $event = $reservation->events()->sole();

    expect($reservation->fresh())
        ->user_id->toBe($actor->id)
        ->status->toBe(ReservationStatus::Active)
        ->active_unit_id->toBe($unit->id)
        ->client_name->toBe('Cliente Inventado')
        ->client_document_type->toBe(DocumentType::Cc)
        ->client_document_number->toBe('1020304')
        ->client_phone->toBe('+573001112233')
        ->client_email->toBeNull()
        ->agreed_price->toBe(120_000_000)
        ->reservation_amount->toBe(5_000_000)
        ->down_payment_percent->toBe(30)
        ->down_payment_installments->toBe(6)
        ->balance_installments->toBe(36)
        ->amount_received->toBe(5_000_000)
        ->and($reservation->client_consent_at)->not->toBeNull()
        ->and($unit->fresh()?->isReserved())->toBeTrue()
        ->and($event->event)->toBe(ReservationEventType::Created)
        ->and($event->user_id)->toBe($actor->id)
        ->and($event->note)->toBe('Separación registrada');
})->with(['advisor', 'admin']);

it('keeps an optional email when it is written, and refuses an invalid one', function () {
    $reservation = reserve(reservableUnit(), User::factory()->advisor()->create(), ['client_email' => 'Cliente@Example.com']);

    expect($reservation->client_email)->toBe('cliente@example.com')
        ->and(reservationError(fn () => reserve(reservableUnit(), User::factory()->advisor()->create(), ['client_email' => 'no-es-un-correo']), 'client_email'))
        ->not->toBeNull();
});

it('lets an administrator reserve on behalf of an active advisor, recording who registered it', function () {
    $admin = User::factory()->admin()->create();
    $advisor = User::factory()->advisor()->create(['name' => 'Asesora Inventada']);

    $reservation = reserve(reservableUnit(), $admin, ['owner_id' => (string) $advisor->id]);
    $event = $reservation->events()->sole();

    expect($reservation->user_id)->toBe($advisor->id)
        ->and($event->user_id)->toBe($admin->id)
        ->and($event->note)->toBe('Separación registrada a nombre de Asesora Inventada');
});

it('only lets an administrator choose an active advisor as the owner', function (string $owner) {
    $candidate = match ($owner) {
        'editor' => User::factory()->editor()->create(),
        'another admin' => User::factory()->admin()->create(),
        'deactivated advisor' => User::factory()->advisor()->deactivated()->create(),
    };

    expect(reservationError(fn () => reserve(reservableUnit(), User::factory()->admin()->create(), ['owner_id' => (string) $candidate->id]), 'owner_id'))
        ->toBe('Elija un asesor activo.')
        ->and(Reservation::query()->count())->toBe(0);
})->with(['editor', 'another admin', 'deactivated advisor']);

it('refuses an advisor reserving on behalf of someone else, and editors altogether', function () {
    $other = User::factory()->advisor()->create();

    expect(fn () => reserve(reservableUnit(), User::factory()->advisor()->create(), ['owner_id' => (string) $other->id]))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => reserve(reservableUnit(), User::factory()->editor()->create()))
        ->toThrow(AuthorizationException::class)
        ->and(Reservation::query()->count())->toBe(0);
});

it('refuses a second reservation of the same unit', function () {
    $unit = reservableUnit();
    reserve($unit, User::factory()->advisor()->create());

    expect(reservationError(fn () => reserve($unit, User::factory()->advisor()->create())))->toBe('Esta unidad ya está separada.')
        ->and($unit->reservations()->count())->toBe(1);
});

it('refuses a blocked or sold unit', function (string $state, string $message) {
    $unit = reservableUnit();
    $unit->forceFill(['status' => $state])->save();

    expect(reservationError(fn () => reserve($unit, User::factory()->advisor()->create())))->toBe($message)
        ->and(Reservation::query()->count())->toBe(0);
})->with([
    ['blocked', 'Esta unidad no se puede separar: está bloqueada.'],
    ['sold', 'Esta unidad no se puede separar: está vendida.'],
]);

it('reserves units of a draft project with complete terms, but not of one without them', function () {
    $draft = reservableUnit(['published_at' => null]);
    $incomplete = reservableUnit(['balance_installments' => null]);

    reserve($draft, User::factory()->advisor()->create());

    expect($draft->reservations()->count())->toBe(1)
        ->and(reservationError(fn () => reserve($incomplete, User::factory()->advisor()->create())))
        ->toBe('El proyecto aún no tiene condiciones de venta completas: no se puede separar.');
});

it('refuses a unit whose price is not above the project\'s reservation amount', function () {
    $unit = reservableUnit(['reservation_amount' => 120_000_000]);

    expect(reservationError(fn () => reserve($unit, User::factory()->advisor()->create())))
        ->toBe('El valor de la separación del proyecto no es menor que el precio de esta unidad: revise las condiciones del proyecto.');
});

it('does not let an active reservation past its deadline hold the unit, and closes it on the next reservation', function () {
    $unit = reservableUnit();
    $stale = Reservation::factory()->pastDeadline()->create(['unit_id' => $unit->id]);

    expect($unit->fresh()?->isReserved())->toBeFalse()
        ->and(Reservation::query()->current()->count())->toBe(0);

    $new = reserve($unit, User::factory()->advisor()->create());
    $expiry = $stale->events()->sole();

    expect($stale->fresh()?->status)->toBe(ReservationStatus::Expired)
        ->and($expiry->event)->toBe(ReservationEventType::Expired)
        ->and($expiry->user_id)->toBeNull()
        ->and($new->fresh()?->status)->toBe(ReservationStatus::Active)
        ->and($unit->fresh()?->currentReservation?->id)->toBe($new->id);
});

it('keeps the agreed terms when the unit or the project changes, and plans payments on them', function () {
    $unit = reservableUnit();
    $reservation = reserve($unit, User::factory()->advisor()->create());

    $unit->forceFill(['price_per_m2' => 350_000, 'price' => 140_000_000])->save();
    $unit->project->forceFill(['reservation_amount' => 9_000_000, 'down_payment_percent' => 50, 'balance_installments' => 12])->save();

    $plan = $reservation->fresh()?->installmentPlan();

    expect($reservation->fresh())
        ->agreed_price->toBe(120_000_000)
        ->reservation_amount->toBe(5_000_000)
        ->down_payment_percent->toBe(30)
        ->balance_installments->toBe(36)
        ->and($plan?->price)->toBe(120_000_000)
        ->and($plan?->downPayment)->toBe(36_000_000)
        ->and($plan?->balanceInstallments)->toHaveCount(36);
});

it('sets the deadline at the end of the day in Bogotá, also near midnight UTC', function (string $now, int $days, string $deadline) {
    $this->travelTo(new DateTimeImmutable($now));

    $reservation = reserve(reservableUnit(['reservation_days' => $days]), User::factory()->advisor()->create());

    expect($reservation->fresh()?->expires_at->utc()->format('Y-m-d H:i:s'))->toBe($deadline);
})->with([
    'morning in Bogotá' => ['2026-06-15 15:00:00 UTC', 8, '2026-06-24 04:59:59'],
    'still the 15th in Bogotá, the 16th in UTC' => ['2026-06-16 03:30:00 UTC', 8, '2026-06-24 04:59:59'],
    'one day' => ['2026-06-15 15:00:00 UTC', 1, '2026-06-17 04:59:59'],
]);

it('validates the client and the payment', function (array $overrides, string $field) {
    expect(reservationError(fn () => reserve(reservableUnit(), User::factory()->advisor()->create(), $overrides), $field))->not->toBeNull()
        ->and(Reservation::query()->count())->toBe(0);
})->with([
    'no name' => [['client_name' => '  '], 'client_name'],
    'name too long' => [['client_name' => str_repeat('a', 121)], 'client_name'],
    'unknown document type' => [['client_document_type' => 'license'], 'client_document_type'],
    'no document number' => [['client_document_number' => ''], 'client_document_number'],
    'document number with symbols' => [['client_document_number' => '12#34'], 'client_document_number'],
    'not a Colombian phone' => [['client_phone' => '12345'], 'client_phone'],
    'no consent' => [['client_consent' => false], 'client_consent'],
    'nothing received' => [['amount_received' => '0'], 'amount_received'],
    'amount with decimals' => [['amount_received' => '5.000.000,50'], 'amount_received'],
    'no payment date' => [['received_on' => ''], 'received_on'],
    'payment date not a date' => [['received_on' => '15/06/2026'], 'received_on'],
]);

it('refuses a payment date after the reservation day in Bogotá', function () {
    // 03:00 UTC of June 16 is June 15 in Bogotá.
    $this->travelTo(new DateTimeImmutable('2026-06-16 03:00:00 UTC'));
    $advisor = User::factory()->advisor()->create();

    expect(reservationError(fn () => reserve(reservableUnit(), $advisor, ['received_on' => '2026-06-16']), 'received_on'))
        ->toBe('La fecha del pago no puede ser posterior a la fecha de la separación.');

    $reservation = reserve(reservableUnit(), $advisor, ['received_on' => '2026-06-14']);

    expect($reservation->fresh()?->received_on->toDateString())->toBe('2026-06-14');
});

it('turns a lock wait or a deadlock into the "another advisor" message, also inside another transaction', function (int $code, string $message) {
    $unit = reservableUnit();
    $armed = true;

    DB::connection()->beforeExecuting(function (string $sql) use (&$armed, $code, $message): void {
        if ($armed && str_contains($sql, 'for update nowait')) {
            // MariaDB's own messages: Laravel recognizes them as concurrency errors.
            $previous = new PDOException($message);
            $previous->errorInfo = ['HY000', $code, $message];

            throw new QueryException('mysql', $sql, [], $previous);
        }
    });

    try {
        expect(reservationError(fn () => reserve($unit, User::factory()->advisor()->create())))
            ->toBe('Otro asesor está separando esta unidad en este momento. Intente de nuevo en unos segundos.')
            ->and(Reservation::query()->count())->toBe(0);
    } finally {
        $armed = false;
    }
})->with([
    'lock wait (1205)' => [1205, 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction'],
    'deadlock (1213)' => [1213, 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'],
]);

it('hides the client\'s data when serialized', function () {
    $data = Reservation::factory()->create()->toArray();

    expect(array_intersect(array_keys($data), Reservation::CLIENT_COLUMNS))->toBe([])
        ->and($data)->toHaveKey('agreed_price');
});
