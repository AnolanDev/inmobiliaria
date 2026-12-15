<?php

use App\Actions\Reservations\ConvertReservation;
use App\Actions\Reservations\ExtendReservation;
use App\Actions\Reservations\ReleaseReservation;
use App\Actions\Units\UnitHistory;
use App\Enums\ReservationEventType;
use App\Enums\ReservationStatus;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\ReservationEvent;
use App\Models\UnitEvent;
use App\Models\User;
use App\Support\ReservationDeadline;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Release (owner or administrator), extend and convert into a sale
 * (administrators): only a current reservation, always with a note, the
 * change and its events in one transaction.
 */

/**
 * A current reservation made through the real action (with its "created" event).
 */
function currentReservation(?User $owner = null): Reservation
{
    return reserve(reservableUnit(), $owner ?? User::factory()->advisor()->create());
}

/**
 * Reservations that are not current: past their deadline (still active),
 * released, expired or converted.
 *
 * @return array<string, array{Closure(): Reservation}>
 */
function closedReservations(): array
{
    return [
        'past its deadline' => [fn () => Reservation::factory()->pastDeadline()->create()],
        'released' => [fn () => Reservation::factory()->released()->create()],
        'expired' => [fn () => Reservation::factory()->create(['status' => ReservationStatus::Expired])],
        'converted' => [fn () => Reservation::factory()->create(['status' => ReservationStatus::Converted])],
    ];
}

describe('release', function () {
    it('frees the unit, with its event and note, for the owner or an administrator', function (string $who) {
        $owner = User::factory()->advisor()->create();
        $reservation = currentReservation($owner);
        $actor = $who === 'owner' ? $owner : User::factory()->admin()->create();

        app(ReleaseReservation::class)->handle($reservation, '  El cliente desistió.  ', $actor);

        $event = $reservation->events()->get()->last();

        expect($reservation->fresh()?->status)->toBe(ReservationStatus::Released)
            ->and($reservation->unit->currentReservation()->exists())->toBeFalse()
            ->and($event?->event)->toBe(ReservationEventType::Released)
            ->and($event?->note)->toBe('El cliente desistió.')
            ->and($event?->user_id)->toBe($actor->id);
    })->with(['owner', 'admin']);

    it('is refused to another advisor and to editors', function (string $role) {
        $reservation = currentReservation();

        expect(fn () => app(ReleaseReservation::class)->handle($reservation, 'Nota', User::factory()->{$role}()->create()))
            ->toThrow(AuthorizationException::class);

        expect($reservation->fresh()?->status)->toBe(ReservationStatus::Active);
    })->with(['advisor', 'editor']);

    it('requires a note', function () {
        $reservation = currentReservation();

        expect(reservationError(fn () => app(ReleaseReservation::class)->handle($reservation, '   ', $reservation->user), 'note'))
            ->toBe('Escriba una nota que explique el cambio.');
    });

    it('works only on a current reservation', function (Closure $closed) {
        $reservation = $closed();

        expect(reservationError(fn () => app(ReleaseReservation::class)->handle($reservation, 'Nota', User::factory()->admin()->create()), 'reservation'))
            ->toStartWith('Esta separación ya no está vigente')
            ->and(ReservationEvent::query()->where('reservation_id', $reservation->id)->count())->toBe(0);
    })->with(closedReservations());

    it('answers at once when someone else holds the unit', function () {
        $reservation = currentReservation();
        $armed = true;

        DB::connection()->beforeExecuting(function (string $sql) use (&$armed): void {
            if ($armed && str_contains($sql, 'for update nowait')) {
                $message = 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction';
                $previous = new PDOException($message);
                $previous->errorInfo = ['HY000', 1205, $message];

                throw new QueryException('mysql', $sql, [], $previous);
            }
        });

        try {
            expect(reservationError(fn () => app(ReleaseReservation::class)->handle($reservation, 'Nota', $reservation->user)))
                ->toBe('Otra persona está modificando esta unidad en este momento. Inténtelo de nuevo en unos segundos.');
        } finally {
            $armed = false;
        }

        expect($reservation->fresh()?->status)->toBe(ReservationStatus::Active);
    });
});

describe('extend', function () {
    it('moves the deadline to the end of the day, days later, with its history', function () {
        $reservation = currentReservation();
        $before = $reservation->expires_at->copy();
        $admin = User::factory()->admin()->create();

        app(ExtendReservation::class)->handle($reservation, '3', 'Pidió unos días más.', $admin);

        $extension = $reservation->extensions()->sole();
        $expected = ReservationDeadline::for($before, 3);

        expect($reservation->fresh()?->expires_at->equalTo($expected))->toBeTrue()
            ->and($expected->setTimezone('America/Bogota')->format('H:i:s'))->toBe('23:59:59')
            ->and($expected->setTimezone('America/Bogota')->toDateString())
            ->toBe($before->copy()->setTimezone('America/Bogota')->addDays(3)->toDateString())
            ->and($extension)
            ->days->toBe(3)
            ->user_id->toBe($admin->id)
            ->note->toBe('Pidió unos días más.')
            ->and($extension->expires_before->equalTo($before))->toBeTrue()
            ->and($extension->expires_after->equalTo($expected))->toBeTrue()
            ->and($reservation->events()->get()->last()?->event)->toBe(ReservationEventType::Extended);
    });

    it('takes 1 to the configured maximum of days', function (mixed $days) {
        $reservation = currentReservation();

        expect(reservationError(fn () => app(ExtendReservation::class)->handle($reservation, $days, 'Nota', User::factory()->admin()->create()), 'days'))
            ->toBe('Prorróguela de 1 a 8 días.');
    })->with([0, 9, '2.5', 'tres', '']);

    it('follows config/reservations.php', function () {
        config(['reservations.extensions.max_days' => 3]);
        $reservation = currentReservation();

        expect(reservationError(fn () => app(ExtendReservation::class)->handle($reservation, 4, 'Nota', User::factory()->admin()->create()), 'days'))
            ->toBe('Prorróguela de 1 a 3 días.');
    });

    it('allows at most the configured number of extensions', function () {
        $reservation = currentReservation();
        $admin = User::factory()->admin()->create();

        app(ExtendReservation::class)->handle($reservation, 8, 'Primera prórroga', $admin);
        app(ExtendReservation::class)->handle($reservation, 8, 'Segunda prórroga', $admin);

        expect(reservationError(fn () => app(ExtendReservation::class)->handle($reservation, 1, 'Tercera prórroga', $admin), 'reservation'))
            ->toBe('Esta separación ya tuvo 2 prórrogas: conviértala en venta o libérela.')
            ->and($reservation->extensions()->count())->toBe(2);
    });

    it('requires a note of up to 1.000 characters', function (string $note, string $message) {
        $reservation = currentReservation();

        expect(reservationError(fn () => app(ExtendReservation::class)->handle($reservation, 2, $note, User::factory()->admin()->create()), 'note'))
            ->toBe($message)
            ->and($reservation->extensions()->count())->toBe(0);
    })->with([
        'empty' => ['  ', 'Escriba una nota que explique el cambio.'],
        'too long' => [str_repeat('a', 1001), 'La nota puede tener hasta 1.000 caracteres.'],
    ]);

    it('is only for administrators, not even the owner', function () {
        $reservation = currentReservation();

        expect(fn () => app(ExtendReservation::class)->handle($reservation, 2, 'Nota', $reservation->user))
            ->toThrow(AuthorizationException::class);
    });

    it('works only on a current reservation', function (Closure $closed) {
        $reservation = $closed();

        expect(reservationError(fn () => app(ExtendReservation::class)->handle($reservation, 2, 'Nota', User::factory()->admin()->create()), 'reservation'))
            ->toStartWith('Esta separación ya no está vigente');
    })->with(closedReservations());
});

describe('convert into a sale', function () {
    it('closes the reservation and sells the unit, each with its event', function () {
        $reservation = currentReservation();
        $unit = $reservation->unit;
        $price = $unit->price;
        $admin = User::factory()->admin()->create();

        app(ConvertReservation::class)->handle($reservation, 'Firmó la promesa de compraventa.', $admin);

        $unitEvent = UnitEvent::query()->where('unit_id', $unit->id)->latest('id')->first();

        expect($reservation->fresh()?->status)->toBe(ReservationStatus::Converted)
            ->and($reservation->events()->get()->last()?->event)->toBe(ReservationEventType::Converted)
            ->and($unit->fresh())->status->toBe(UnitStatus::Sold)->price->toBe($price)
            ->and($unitEvent)
            ->from_status->toBe(UnitStatus::Available)
            ->to_status->toBe(UnitStatus::Sold)
            ->reservation_id->toBe($reservation->id)
            ->user_id->toBe($admin->id)
            // The free-text note stays with the reservation; every role reads the unit's history.
            ->note->toBe('Vendida por la separación #'.$reservation->id.'.')
            ->and($reservation->events()->get()->last()?->note)->toBe('Firmó la promesa de compraventa.');
    });

    it('saves nothing if the unit\'s event fails', function () {
        $reservation = currentReservation();
        $this->mock(UnitHistory::class)->shouldReceive('status')->andThrow(new RuntimeException('Falla simulada'));

        expect(fn () => app(ConvertReservation::class)->handle($reservation, 'Nota', User::factory()->admin()->create()))
            ->toThrow(RuntimeException::class, 'Falla simulada');

        expect($reservation->fresh()?->status)->toBe(ReservationStatus::Active)
            ->and($reservation->events()->count())->toBe(1)
            ->and($reservation->unit->fresh()?->status)->toBe(UnitStatus::Available);
    });

    it('is only for administrators, not even the owner', function () {
        $reservation = currentReservation();

        expect(fn () => app(ConvertReservation::class)->handle($reservation, 'Nota', $reservation->user))
            ->toThrow(AuthorizationException::class);
    });

    it('works only on a current reservation', function (Closure $closed) {
        $reservation = $closed();
        $unitStatus = $reservation->unit->status;

        expect(reservationError(fn () => app(ConvertReservation::class)->handle($reservation, 'Nota', User::factory()->admin()->create()), 'reservation'))
            ->toStartWith('Esta separación ya no está vigente')
            ->and($reservation->unit->fresh()?->status)->toBe($unitStatus);
    })->with(closedReservations());

    it('requires a note', function () {
        $reservation = currentReservation();

        expect(reservationError(fn () => app(ConvertReservation::class)->handle($reservation, '', User::factory()->admin()->create()), 'note'))
            ->toBe('Escriba una nota que explique el cambio.');
    });
});

it('keeps a deadline extended near midnight UTC on the right Bogotá day', function () {
    // 03:30 UTC on June 15 is 22:30 on June 14 in Bogotá.
    Carbon::setTestNow('2026-06-15 03:30:00');
    $reservation = currentReservation();

    expect($reservation->expires_at->setTimezone('America/Bogota')->toDateTimeString())->toBe('2026-06-22 23:59:59');

    app(ExtendReservation::class)->handle($reservation, 2, 'Nota', User::factory()->admin()->create());

    expect($reservation->fresh()?->expires_at->setTimezone('America/Bogota')->toDateTimeString())->toBe('2026-06-24 23:59:59');
});
