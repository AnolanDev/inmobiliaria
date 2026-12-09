<?php

use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/*
 * The CHECK constraints, the unique active reservation per unit and the
 * triggers protect reservations and their histories even from writes that
 * skip the application (imports, phpMyAdmin).
 */

/**
 * A valid reservation row for an invented client; reserved at 15:00 UTC
 * (10:00 in Bogotá) of 2026-06-15.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function reservationRow(array $overrides = []): array
{
    return array_merge([
        'unit_id' => Unit::factory()->create()->id,
        'user_id' => User::factory()->advisor()->create()->id,
        'client_name' => 'Cliente Inventado',
        'client_document_type' => 'cc',
        'client_document_number' => '10203040',
        'client_phone' => '+573001112233',
        'client_email' => null,
        'client_consent_at' => '2026-06-15 15:00:00',
        'agreed_price' => 120_000_000,
        'reservation_amount' => 5_000_000,
        'down_payment_percent' => 30,
        'down_payment_installments' => 6,
        'balance_installments' => 36,
        'amount_received' => 5_000_000,
        'received_on' => '2026-06-15',
        'reserved_at' => '2026-06-15 15:00:00',
        'expires_at' => '2026-06-24 04:59:59',
        'status' => 'active',
    ], $overrides);
}

it('accepts a complete reservation and derives its active unit', function () {
    $id = DB::table('reservations')->insertGetId($row = reservationRow());

    expect(DB::table('reservations')->where('id', $id)->value('active_unit_id'))->toBe($row['unit_id']);

    DB::table('reservations')->where('id', $id)->update(['status' => 'released']);

    expect(DB::table('reservations')->where('id', $id)->value('active_unit_id'))->toBeNull();
});

it('rejects invalid reservations with the right constraint', function (array $overrides, string $constraint) {
    expect(fn () => DB::table('reservations')->insert(reservationRow($overrides)))
        ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
})->with([
    'unknown status' => [['status' => 'pending'], 'reservations_status_valid'],
    'unknown document type' => [['client_document_type' => 'license'], 'reservations_document_type_valid'],
    'no client name' => [['client_name' => ''], 'reservations_client_present'],
    'no document number' => [['client_document_number' => ''], 'reservations_client_present'],
    'no phone' => [['client_phone' => ''], 'reservations_client_present'],
    'agreed price of 0' => [['agreed_price' => 0, 'reservation_amount' => 0], 'reservations_agreed_price_positive'],
    'reservation amount equal to the price' => [['reservation_amount' => 120_000_000], 'reservations_amount_below_price'],
    'down payment of 0 %' => [['down_payment_percent' => 0], 'reservations_down_payment_percent_range'],
    'down payment over 100 %' => [['down_payment_percent' => 101], 'reservations_down_payment_percent_range'],
    'no down payment installments' => [['down_payment_installments' => 0], 'reservations_down_payment_installments_range'],
    'too many down payment installments' => [['down_payment_installments' => 121], 'reservations_down_payment_installments_range'],
    'no balance installments' => [['balance_installments' => 0], 'reservations_balance_installments_range'],
    'too many balance installments' => [['balance_installments' => 361], 'reservations_balance_installments_range'],
    'nothing received' => [['amount_received' => 0], 'reservations_amount_received_positive'],
    'paid after the reservation day in Bogotá' => [['received_on' => '2026-06-16'], 'reservations_received_not_after_reserved'],
    'deadline before the reservation' => [['expires_at' => '2026-06-15 14:00:00'], 'reservations_expires_after_reserved'],
]);

it('compares the payment date with the reservation date in Bogotá, not in UTC', function () {
    // 02:00 UTC of June 16 is still June 15 in Bogotá.
    expect(fn () => DB::table('reservations')->insert(reservationRow(['reserved_at' => '2026-06-16 02:00:00', 'received_on' => '2026-06-16'])))
        ->toThrow(QueryException::class, 'CONSTRAINT `reservations_received_not_after_reserved` failed');

    DB::table('reservations')->insert(reservationRow(['reserved_at' => '2026-06-16 02:00:00', 'received_on' => '2026-06-15']));

    expect(DB::table('reservations')->count())->toBe(1);
});

it('allows one active reservation per unit, and any number of closed ones', function () {
    $unitId = Unit::factory()->create()->id;
    DB::table('reservations')->insert(reservationRow(['unit_id' => $unitId, 'status' => 'expired']));
    DB::table('reservations')->insert(reservationRow(['unit_id' => $unitId, 'status' => 'released']));
    DB::table('reservations')->insert(reservationRow(['unit_id' => $unitId]));

    expect(fn () => DB::table('reservations')->insert(reservationRow(['unit_id' => $unitId])))
        ->toThrow(UniqueConstraintViolationException::class, 'reservations_active_unit_id_unique');
});

/**
 * @return array<string, array<string, mixed>>
 */
function reservationHistoryRows(Reservation $reservation, int $userId): array
{
    return [
        'reservation_events' => [
            'reservation_id' => $reservation->id, 'unit_id' => $reservation->unit_id, 'event' => 'created',
            'user_id' => $userId, 'note' => 'Separación registrada', 'occurred_at' => now(),
        ],
        'reservation_term_changes' => [
            'reservation_id' => $reservation->id, 'user_id' => $userId,
            'agreed_price_before' => 120_000_000, 'agreed_price_after' => 115_000_000,
            'reservation_amount_before' => 5_000_000, 'reservation_amount_after' => 5_000_000,
            'down_payment_percent_before' => 30, 'down_payment_percent_after' => 20,
            'down_payment_installments_before' => 6, 'down_payment_installments_after' => 6,
            'balance_installments_before' => 36, 'balance_installments_after' => 48,
            'note' => 'Condiciones negociadas', 'occurred_at' => now(),
        ],
        'reservation_extensions' => [
            'reservation_id' => $reservation->id, 'user_id' => $userId, 'days' => 3,
            'expires_before' => $reservation->expires_at, 'expires_after' => $reservation->expires_at->copy()->addDays(3),
            'note' => 'Prórroga', 'occurred_at' => now(),
        ],
    ];
}

describe('histories', function () {
    it('are append-only: rows cannot be changed or deleted', function (string $table) {
        $reservation = Reservation::factory()->create();
        $row = reservationHistoryRows($reservation, User::factory()->admin()->create()->id)[$table];
        $id = DB::table($table)->insertGetId($row);

        expect(fn () => DB::table($table)->where('id', $id)->update(['note' => 'Otra nota']))
            ->toThrow(QueryException::class, $table.' is append-only: rows cannot be changed')
            ->and(fn () => DB::table($table)->where('id', $id)->delete())
            ->toThrow(QueryException::class, $table.' is append-only: rows cannot be deleted')
            ->and(DB::table($table)->where('id', $id)->value('note'))->toBe($row['note']);
    })->with(['reservation_events', 'reservation_term_changes', 'reservation_extensions']);

    it('require a note', function (string $table, string $constraint) {
        $row = reservationHistoryRows(Reservation::factory()->create(), User::factory()->admin()->create()->id)[$table];

        expect(fn () => DB::table($table)->insert(['note' => ''] + $row))
            ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
    })->with([
        ['reservation_events', 'reservation_events_note_present'],
        ['reservation_term_changes', 'reservation_term_changes_note_present'],
        ['reservation_extensions', 'reservation_extensions_note_present'],
    ]);

    it('keep an extension\'s days in range and its new deadline later', function (Closure $overrides, string $constraint) {
        $reservation = Reservation::factory()->create();
        $row = reservationHistoryRows($reservation, User::factory()->admin()->create()->id)['reservation_extensions'];

        expect(fn () => DB::table('reservation_extensions')->insert(array_merge($row, $overrides($reservation))))
            ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
    })->with([
        'no days' => [fn () => ['days' => 0], 'reservation_extensions_days_range'],
        'more than a month' => [fn () => ['days' => 32], 'reservation_extensions_days_range'],
        'same deadline' => [fn (Reservation $reservation) => ['expires_after' => $reservation->expires_at], 'reservation_extensions_later'],
    ]);

    it('accept only known events, and a missing person only when the system expires', function (array $overrides, ?string $constraint) {
        $row = array_merge(reservationHistoryRows(Reservation::factory()->create(), User::factory()->create()->id)['reservation_events'], $overrides);

        if ($constraint === null) {
            DB::table('reservation_events')->insert($row);
            expect(DB::table('reservation_events')->count())->toBe(1);
        } else {
            expect(fn () => DB::table('reservation_events')->insert($row))
                ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
        }
    })->with([
        'unknown event' => [['event' => 'cancelled'], 'reservation_events_event_valid'],
        'created by nobody' => [['user_id' => null], 'reservation_events_user_unless_expired'],
        'expired by the system' => [['event' => 'expired', 'user_id' => null], null],
    ]);

    it('keep a reservation with history from being deleted', function () {
        $reservation = Reservation::factory()->create();
        DB::table('reservation_events')->insert(reservationHistoryRows($reservation, User::factory()->create()->id)['reservation_events']);

        expect(fn () => DB::table('reservations')->where('id', $reservation->id)->delete())
            ->toThrow(QueryException::class, 'CONSTRAINT `reservation_events_reservation_id_foreign`');
    });
});

it('keeps a reservation with term changes, and a unit with reservation events, from being deleted', function () {
    $reservation = Reservation::factory()->create();
    $rows = reservationHistoryRows($reservation, User::factory()->admin()->create()->id);
    DB::table('reservation_term_changes')->insert($rows['reservation_term_changes']);

    expect(fn () => DB::table('reservations')->where('id', $reservation->id)->delete())
        ->toThrow(QueryException::class, 'CONSTRAINT `reservation_term_changes_reservation_id_foreign`');

    // An event of a unit that no reservation points to any more.
    $other = Reservation::factory()->create();
    $eventUnitId = $other->unit_id;
    DB::table('reservation_events')->insert(reservationHistoryRows($other, $other->user_id)['reservation_events']);
    DB::table('reservations')->where('id', $other->id)->update(['unit_id' => Unit::factory()->create()->id]);

    expect(fn () => DB::table('units')->where('id', $eventUnitId)->delete())
        ->toThrow(QueryException::class, 'CONSTRAINT `reservation_events_unit_id_foreign`');
});

it('keeps a unit or an advisor with reservations from being deleted', function () {
    $reservation = Reservation::factory()->create();

    expect(fn () => DB::table('units')->where('id', $reservation->unit_id)->delete())
        ->toThrow(QueryException::class, 'CONSTRAINT `reservations_unit_id_foreign`')
        ->and(fn () => DB::table('users')->where('id', $reservation->user_id)->delete())
        ->toThrow(QueryException::class, 'CONSTRAINT `reservations_user_id_foreign`');
});

it('links a unit event only to a reservation that exists', function () {
    $unit = Unit::factory()->create();
    $row = [
        'unit_id' => $unit->id, 'user_id' => User::factory()->admin()->create()->id, 'from_status' => 'available',
        'to_status' => 'sold', 'note' => 'Venta de prueba', 'occurred_at' => now(),
    ];

    expect(fn () => DB::table('unit_events')->insert($row + ['reservation_id' => 999_999_999]))
        ->toThrow(QueryException::class, 'CONSTRAINT `unit_events_reservation_id_foreign`');

    $reservation = Reservation::factory()->create(['unit_id' => $unit->id]);
    DB::table('unit_events')->insert($row + ['reservation_id' => $reservation->id]);

    expect(fn () => DB::table('reservations')->where('id', $reservation->id)->delete())
        ->toThrow(QueryException::class, 'CONSTRAINT `unit_events_reservation_id_foreign`');
});
