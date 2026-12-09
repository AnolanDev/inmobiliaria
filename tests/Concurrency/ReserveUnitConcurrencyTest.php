<?php

use App\Actions\Reservations\ExpireOverdueReservations;
use App\Actions\Reservations\ReserveUnit;
use App\Enums\ReservationStatus;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
 * Two real connections, outside DatabaseTransactions: the setup rows are
 * committed so that each connection sees the other's locks, and afterEach
 * deletes them (beforeEach also removes leftovers of an interrupted run).
 * The action under test always runs inside an outer transaction that is
 * rolled back, so the history rows it may write (which can never be deleted)
 * are never committed.
 */

const CONCURRENCY_PROJECT = 'Concurrencia de prueba';

const CONCURRENCY_EMAIL_DOMAIN = '@concurrencia.example.com';

/**
 * Runs the action inside a transaction that is always rolled back.
 *
 * @template TResult
 *
 * @param  Closure(): TResult  $action
 * @return TResult
 */
function rolledBack(Closure $action): mixed
{
    DB::beginTransaction();

    try {
        $result = $action();
        // The action left no transaction of its own open.
        expect(DB::transactionLevel())->toBe(1);

        return $result;
    } finally {
        DB::rollBack(0);
    }
}

function concurrencyProject(): Project
{
    return Project::factory()->create([
        'name' => CONCURRENCY_PROJECT,
        'municipality_id' => Municipality::query()->value('id'),
        'reservation_amount' => 5_000_000,
        'down_payment_percent' => 30,
        'down_payment_installments' => 6,
        'balance_installments' => 36,
    ]);
}

/**
 * @return array<string, mixed>
 */
function concurrencyClient(): array
{
    return [
        'client_name' => 'Cliente Inventado',
        'client_document_type' => 'cc',
        'client_document_number' => '10203040',
        'client_phone' => '3001112233',
        'client_consent' => true,
        'amount_received' => '5.000.000',
        'received_on' => now()->setTimezone('America/Bogota')->toDateString(),
    ];
}

function removeConcurrencyData(): void
{
    $projectIds = Project::query()->where('name', CONCURRENCY_PROJECT)->pluck('id');
    $userIds = User::query()->where('email', 'like', '%'.CONCURRENCY_EMAIL_DOMAIN)->pluck('id');

    // Reservations first (they point to the units); they never have history rows here.
    Reservation::query()->whereIn('unit_id', Unit::query()->whereIn('project_id', $projectIds)->select('id'))->delete();
    Unit::query()->whereIn('project_id', $projectIds)->delete();
    Project::query()->whereKey($projectIds)->delete();
    User::query()->whereKey($userIds)->delete();
}

beforeEach(function () {
    removeConcurrencyData();
    config(['database.connections.concurrency_other' => config('database.connections.mysql')]);
});

afterEach(function () {
    DB::connection('concurrency_other')->rollBack();
    DB::purge('concurrency_other');
    removeConcurrencyData();
});

it('answers at once with the "another advisor" message while another connection holds the unit', function () {
    $unit = Unit::factory()->for(concurrencyProject())->create(['area_m2' => '400.00', 'price_per_m2' => 300_000]);
    $advisor = User::factory()->advisor()->create(['email' => 'asesor'.CONCURRENCY_EMAIL_DOMAIN]);

    // Connection A: another advisor's transaction holds the unit's row.
    $other = DB::connection('concurrency_other');
    $other->beginTransaction();
    $other->table('units')->where('id', $unit->id)->lockForUpdate()->first();

    // Connection B (the default one): the real action.
    $started = microtime(true);
    $message = rolledBack(function () use ($unit, $advisor): ?string {
        try {
            app(ReserveUnit::class)->handle($unit, concurrencyClient(), $advisor);
        } catch (ValidationException $exception) {
            return $exception->errors()['unit'][0] ?? null;
        }

        return null;
    });

    expect($message)->toBe('Otro asesor está separando esta unidad en este momento. Intente de nuevo en unos segundos.')
        ->and(microtime(true) - $started)->toBeLessThan(2.0)
        ->and(Reservation::query()->where('unit_id', $unit->id)->count())->toBe(0);
});

it('reserves a unit without waiting for another connection that is reserving the next unit', function () {
    $project = concurrencyProject();
    $unit = Unit::factory()->for($project)->create(['code' => 'C-01', 'area_m2' => '400.00', 'price_per_m2' => 300_000]);
    $next = Unit::factory()->for($project)->create(['code' => 'C-02', 'area_m2' => '400.00', 'price_per_m2' => 300_000]);
    $advisor = User::factory()->advisor()->create(['email' => 'asesor'.CONCURRENCY_EMAIL_DOMAIN]);

    // Connection A: an uncommitted reservation of the unit with the next id,
    // right after this unit's place in the reservations' indexes. A locking
    // read of this unit's reservations would wait for it (next-key lock).
    $other = DB::connection('concurrency_other');
    $other->beginTransaction();
    $other->table('reservations')->insert(
        Reservation::factory()->make(['unit_id' => $next->id, 'user_id' => $advisor->id])->getAttributes(),
    );

    // Connection B: the real action, on the other unit.
    $started = microtime(true);
    $reservationId = rolledBack(fn (): int => app(ReserveUnit::class)->handle($unit, concurrencyClient(), $advisor)->id);

    expect($reservationId)->toBeGreaterThan(0)
        ->and(microtime(true) - $started)->toBeLessThan(2.0);
});

it('skips an overdue reservation whose unit another connection holds, and expires it on the next run', function () {
    $unit = Unit::factory()->for(concurrencyProject())->create(['area_m2' => '400.00', 'price_per_m2' => 300_000]);
    $advisor = User::factory()->advisor()->create(['email' => 'asesor'.CONCURRENCY_EMAIL_DOMAIN]);
    $overdue = Reservation::factory()->pastDeadline()->create(['unit_id' => $unit->id, 'user_id' => $advisor->id]);

    $other = DB::connection('concurrency_other');
    $other->beginTransaction();
    $other->table('units')->where('id', $unit->id)->lockForUpdate()->first();

    $started = microtime(true);
    $status = rolledBack(function () use ($overdue): ReservationStatus {
        $result = app(ExpireOverdueReservations::class)->handle();
        expect($result['skipped'])->toBeGreaterThanOrEqual(1);

        return Reservation::query()->findOrFail($overdue->id)->status;
    });

    expect($status)->toBe(ReservationStatus::Active)
        ->and(microtime(true) - $started)->toBeLessThan(2.0);

    // The other connection lets go: the next run expires it.
    $other->rollBack();

    $status = rolledBack(function () use ($overdue): ReservationStatus {
        app(ExpireOverdueReservations::class)->handle();

        return Reservation::query()->findOrFail($overdue->id)->status;
    });

    expect($status)->toBe(ReservationStatus::Expired);
});
