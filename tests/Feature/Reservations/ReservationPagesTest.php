<?php

use App\Enums\ReservationEventType;
use App\Enums\ReservationStatus;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use App\Support\Format;
use App\Support\InstallmentPlan;
use App\Support\ReservationDeadline;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * The reservation screens: the list (every seller, the client only on
 * their own), the detail (owner and administrators) with its actions, and
 * "Reserve" from a unit, with the plan that will be agreed.
 */

function reservationForm(User $actor, Unit $unit): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.reservations.create', ['unit' => $unit]);
}

function reservationPage(User $actor, Reservation $reservation): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.reservations.show', ['reservation' => $reservation]);
}

function reservationList(User $actor): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.reservations.index');
}

/**
 * @param  array<string, mixed>  $overrides
 */
function fillReservationForm(Testable $form, array $overrides = []): Testable
{
    foreach (reservationInput($overrides) as $field => $value) {
        $form->set($field, $value);
    }

    return $form;
}

/**
 * The queries an action runs, with the transaction level at each one.
 *
 * @return list<array{sql: string, level: int}>
 */
function queriesDuring(Closure $action): array
{
    $queries = [];
    $listening = true;

    DB::listen(function (QueryExecuted $query) use (&$queries, &$listening): void {
        if ($listening) {
            $queries[] = ['sql' => strtolower($query->sql), 'level' => DB::transactionLevel()];
        }
    });

    try {
        $action();
    } finally {
        $listening = false;
    }

    return $queries;
}

/**
 * The rule of ReserveUnit and every action that writes reservations: the
 * page opens no transaction of its own, and inside the action's
 * transaction no plain read comes before the unit's lock.
 *
 * @param  list<array{sql: string, level: int}>  $queries
 */
function expectUnitLockedFirst(array $queries, int $baseLevel): void
{
    $inside = array_values(array_filter($queries, fn (array $query): bool => $query['level'] > $baseLevel));
    $reads = array_values(array_filter($inside, fn (array $query): bool => str_starts_with($query['sql'], 'select')));

    expect($reads)->not->toBeEmpty()
        ->and($reads[0]['sql'])->toContain('from `units`')->toContain('for update nowait')
        ->and($reads[0]['level'])->toBe($baseLevel + 1);
}

describe('access', function () {
    it('opens the list for advisors and administrators, not editors', function (string $role, int $status) {
        $this->actingAs(User::factory()->{$role}()->create())->get(route('reservations.index'))->assertStatus($status);
    })->with([['admin', 200], ['advisor', 200], ['editor', 403]]);

    it('opens a reservation only for its owner and administrators', function (string $viewer, int $status) {
        $reservation = Reservation::factory()->create();
        $user = match ($viewer) {
            'owner' => $reservation->user,
            default => User::factory()->{$viewer}()->create(),
        };

        $this->actingAs($user)->get(route('reservations.show', $reservation))->assertStatus($status);
    })->with([['owner', 200], ['admin', 200], ['advisor', 403], ['editor', 403]]);

    it('opens the form to reserve only for advisors and administrators', function (string $role, int $status) {
        $this->actingAs(User::factory()->{$role}()->create())->get(route('reservations.create', reservableUnit()))->assertStatus($status);
    })->with([['admin', 200], ['advisor', 200], ['editor', 403]]);

    it('sends guests to the login', function () {
        $this->get(route('reservations.index'))->assertRedirect(route('login'));
    });

    it('shows "Reservations" in the menu only to those who can open it', function (string $role, bool $visible) {
        $response = $this->actingAs(User::factory()->{$role}()->create())->get(route('projects.index'));

        $visible
            ? $response->assertSee('data-test="nav-reservations"', escape: false)
            : $response->assertDontSee('data-test="nav-reservations"', escape: false);
    })->with([['admin', true], ['advisor', true], ['editor', false]]);
});

describe('list', function () {
    it('shows every reservation, the client only to the owner and administrators', function (string $viewer, bool $seesClient) {
        $reservation = Reservation::factory()->create(['client_name' => 'Cliente Lista Inventado']);
        $user = $viewer === 'owner' ? $reservation->user : User::factory()->{$viewer}()->create();

        $list = reservationList($user)->assertSee($reservation->unit->code)->assertSee($reservation->user->name);

        $seesClient ? $list->assertSee('Cliente Lista Inventado') : $list->assertDontSee('Cliente Lista Inventado');

        // Another advisor's client is not even read; the other client columns never are.
        $row = $list->instance()->reservations->firstWhere('id', $reservation->id);

        expect($row?->getAttributes()['client_name'])->toBe($seesClient ? 'Cliente Lista Inventado' : null)
            ->and($row?->getAttributes())->not->toHaveKeys(['client_document_number', 'client_phone', 'client_email']);
    })->with([['owner', true], ['admin', true], ['advisor', false]]);

    it('shows a reservation past its deadline as expired before the scheduled expiry', function () {
        $reservation = Reservation::factory()->pastDeadline()->create();

        reservationList(User::factory()->admin()->create())
            ->assertSeeHtml('data-test="reservation-status-'.$reservation->id.'"')
            ->assertSee('Vencida');

        expect($reservation->fresh()?->status)->toBe(ReservationStatus::Active)
            ->and($reservation->displayStatus())->toBe(ReservationStatus::Expired);
    });

    it('filters by status, owner and project', function () {
        $admin = User::factory()->admin()->create();
        $advisor = User::factory()->advisor()->create();
        $current = Reservation::factory()->create(['user_id' => $advisor->id]);
        $overdue = Reservation::factory()->pastDeadline()->create();
        $expired = Reservation::factory()->create(['status' => ReservationStatus::Expired]);
        $released = Reservation::factory()->released()->create(['user_id' => $advisor->id]);
        $converted = Reservation::factory()->create(['status' => ReservationStatus::Converted]);

        $ids = fn (Testable $list): array => $list->instance()->reservations->pluck('id')->sort()->values()->all();
        $list = reservationList($admin);

        expect($ids($list->set('status', 'current')))->toBe([$current->id])
            ->and($ids($list->set('status', 'expired')))->toBe(collect([$overdue->id, $expired->id])->sort()->values()->all())
            ->and($ids($list->set('status', 'released')))->toBe([$released->id])
            ->and($ids($list->set('status', 'converted')))->toBe([$converted->id])
            ->and($ids($list->set('status', '')->set('owner', (string) $advisor->id)))->toBe([$current->id, $released->id])
            ->and($ids($list->set('owner', '')->set('project', (string) $current->unit->project_id)))->toBe([$current->id]);

        // An advisor filters only by "mine": another owner's id is ignored.
        $own = reservationList($advisor);

        expect($ids($own->set('owner', 'mine')))->toBe([$current->id, $released->id])
            ->and(count($ids($own->set('owner', (string) $admin->id))))->toBe(5);
    });

    it('tells the days left in Bogotá', function () {
        // 03:30 UTC on June 15 is still June 14 in Bogotá.
        $this->travelTo('2026-06-15 03:30:00');
        $endsToday = Reservation::factory()->create(['expires_at' => ReservationDeadline::for(now(), 0)]);
        $endsTomorrow = Reservation::factory()->create(['expires_at' => ReservationDeadline::for(now(), 1)]);
        $endsLater = Reservation::factory()->create(['expires_at' => ReservationDeadline::for(now(), 5)]);

        expect($endsToday->expires_at->setTimezone('America/Bogota')->toDateString())->toBe('2026-06-14');

        reservationList(User::factory()->admin()->create())
            ->assertSeeHtmlInOrder(['data-test="days-left-'.$endsToday->id.'"', 'Vence hoy'])
            ->assertSeeHtmlInOrder(['data-test="days-left-'.$endsTomorrow->id.'"', 'Vence mañana'])
            ->assertSeeHtmlInOrder(['data-test="days-left-'.$endsLater->id.'"', 'Quedan 5 días']);
    });
});

describe('the form to reserve', function () {
    it('shows the plan that will be agreed and the deadline before confirming', function () {
        $unit = reservableUnit();
        $plan = InstallmentPlan::for(120_000_000, 5_000_000, 30, 6, 36);

        reservationForm(User::factory()->advisor()->create(), $unit)
            ->assertSee('Plan que quedará pactado')
            ->assertSee(Format::money(120_000_000))
            ->assertSee(Format::installments($plan->downPaymentInstallments))
            ->assertSee(Format::installments($plan->balanceInstallments))
            ->assertSee(__('It will stay reserved until :date.', ['date' => Format::date(ReservationDeadline::for(now(), 8))]));
    });

    it('registers the reservation and opens it', function () {
        $advisor = User::factory()->advisor()->create();
        $unit = reservableUnit();

        $form = fillReservationForm(reservationForm($advisor, $unit))->call('reserve')->assertHasNoErrors();
        $reservation = Reservation::query()->where('unit_id', $unit->id)->sole();

        $form->assertRedirect(route('reservations.show', $reservation));

        expect($reservation)
            ->user_id->toBe($advisor->id)
            ->client_name->toBe('Cliente Inventado')
            ->agreed_price->toBe(120_000_000);
    });

    it('requires the client\'s authorization', function () {
        $unit = reservableUnit();

        fillReservationForm(reservationForm(User::factory()->advisor()->create(), $unit), ['client_consent' => false])
            ->call('reserve')
            ->assertHasErrors(['client_consent']);

        expect(Reservation::query()->where('unit_id', $unit->id)->exists())->toBeFalse();
    });

    it('warns, without refusing, when the amount received is below the project\'s reservation amount', function () {
        $unit = reservableUnit();

        $form = fillReservationForm(reservationForm(User::factory()->advisor()->create(), $unit), ['amount_received' => '2.000.000'])
            ->assertSeeHtml('data-test="amount-below-reservation"')
            ->call('reserve')
            ->assertHasNoErrors();

        expect(Reservation::query()->where('unit_id', $unit->id)->sole()->amount_received)->toBe(2_000_000);

        fillReservationForm(reservationForm(User::factory()->advisor()->create(), reservableUnit()))
            ->assertDontSeeHtml('data-test="amount-below-reservation"');
    });

    it('saves nothing if the price or the terms changed after the plan was shown, and shows the new plan', function (Closure $change, int $price, int $percent) {
        $unit = reservableUnit();
        $form = fillReservationForm(reservationForm(User::factory()->advisor()->create(), $unit));

        $change($unit);

        $form->call('reserve')
            ->assertSee('El precio o las condiciones cambiaron: revise el plan y confirme de nuevo.')
            ->assertSee(__('Agreed price: :price. Down payment of :percent%.', ['price' => Format::money($price), 'percent' => $percent]));

        expect(Reservation::query()->where('unit_id', $unit->id)->exists())->toBeFalse();

        $form->call('reserve')->assertHasNoErrors();

        expect(Reservation::query()->where('unit_id', $unit->id)->sole())
            ->agreed_price->toBe($price)
            ->down_payment_percent->toBe($percent);
    })->with([
        'the project\'s terms' => [fn (Unit $unit) => $unit->project->forceFill(['down_payment_percent' => 40])->save(), 120_000_000, 40],
        // 400 m² × $ 310.000.
        'the unit\'s price' => [fn (Unit $unit) => $unit->forceFill(['price_per_m2' => 310_000, 'price' => 124_000_000])->save(), 124_000_000, 30],
    ]);

    it('lets an administrator reserve for an active advisor', function () {
        $admin = User::factory()->admin()->create();
        $advisor = User::factory()->advisor()->create(['name' => 'Asesora Elegida']);
        User::factory()->advisor()->create(['name' => 'Asesor Desactivado', 'deactivated_at' => now()]);
        $unit = reservableUnit();

        $form = reservationForm($admin, $unit)
            ->assertSeeHtml('data-test="owner-select"')
            ->assertSee('Asesora Elegida')
            ->assertDontSee('Asesor Desactivado');

        fillReservationForm($form)->set('owner_id', (string) $advisor->id)->call('reserve')->assertHasNoErrors();

        expect(Reservation::query()->where('unit_id', $unit->id)->sole()->user_id)->toBe($advisor->id);
    });

    it('does not let an advisor reserve for someone else', function () {
        $unit = reservableUnit();

        $form = reservationForm(User::factory()->advisor()->create(), $unit)->assertDontSeeHtml('data-test="owner-select"');

        fillReservationForm($form)->set('owner_id', (string) User::factory()->advisor()->create()->id)
            ->call('reserve')
            ->assertForbidden();

        expect(Reservation::query()->where('unit_id', $unit->id)->exists())->toBeFalse();
    });

    it('explains why a unit cannot be reserved instead of showing the form', function (Closure $unit, string $message) {
        reservationForm(User::factory()->advisor()->create(), $unit())
            ->assertSee($message)
            ->assertDontSeeHtml('data-test="confirm-reservation-button"');
    })->with([
        'blocked' => [fn () => tap(reservableUnit(), fn (Unit $unit) => $unit->forceFill(['status' => UnitStatus::Blocked])->save()), 'Esta unidad no se puede separar: está bloqueada.'],
        'reserved' => [fn () => Reservation::factory()->create()->unit, 'Esta unidad ya está separada.'],
        'incomplete terms' => [fn () => reservableUnit(['balance_installments' => null]), 'El proyecto aún no tiene condiciones de venta completas: no se puede separar.'],
    ]);

    it('runs ReserveUnit outside any transaction of the page, locking the unit first', function () {
        $form = fillReservationForm(reservationForm(User::factory()->advisor()->create(), reservableUnit()));
        $baseLevel = DB::transactionLevel();

        expectUnitLockedFirst(queriesDuring(fn () => $form->call('reserve')->assertHasNoErrors()), $baseLevel);
    });
});

describe('the unit page', function () {
    it('offers "Reserve" to sellers when the unit can be reserved', function (string $role, bool $offered) {
        $page = Livewire::actingAs(User::factory()->{$role}()->create())->test('pages::panel.units.show', ['unit' => reservableUnit()]);

        $offered ? $page->assertSeeHtml('data-test="reserve-unit-button"') : $page->assertDontSeeHtml('data-test="reserve-unit-button"');
    })->with([['admin', true], ['advisor', true], ['editor', false]]);

    it('links a reserved unit to its reservation only for the owner and administrators', function (string $viewer, bool $linked) {
        $reservation = Reservation::factory()->create();
        $user = $viewer === 'owner' ? $reservation->user : User::factory()->{$viewer}()->create();

        $page = Livewire::actingAs($user)->test('pages::panel.units.show', ['unit' => $reservation->unit])
            ->assertDontSeeHtml('data-test="reserve-unit-button"');

        $linked ? $page->assertSeeHtml('data-test="view-reservation-button"') : $page->assertDontSeeHtml('data-test="view-reservation-button"');
    })->with([['owner', true], ['admin', true], ['advisor', false], ['editor', false]]);
});

describe('the reservation page', function () {
    it('shows the payment date as the calendar date received, also late in the Bogotá day', function () {
        // 03:30 UTC on June 15 is 22:30 on June 14 in Bogotá: the payment was received on the 14th.
        $this->travelTo('2026-06-15 03:30:00');
        $reservation = reserve(reservableUnit(), User::factory()->advisor()->create(), ['received_on' => '2026-06-14']);

        // Converted to Bogotá, midnight of the 14th would read as the 13th.
        expect(reservationPage($reservation->user, $reservation)->html())->toMatch('#data-test="payment-date"[^>]*>\s*14/06/2026\s*<#');
    });

    it('shows the client, the payment and the agreed plan', function () {
        $reservation = currentPageReservation();

        reservationPage($reservation->user, $reservation)
            ->assertSee('Cliente Inventado')
            ->assertSee('1020304')
            ->assertSee(Format::money(5_000_000))
            ->assertSee(Format::installments($reservation->installmentPlan()->balanceInstallments))
            ->assertSee('Vigente');
    });

    it('offers each action to whom may use it', function (string $viewer, array $buttons) {
        $reservation = currentPageReservation();
        $user = $viewer === 'owner' ? $reservation->user : User::factory()->admin()->create();
        $page = reservationPage($user, $reservation);

        foreach (['release', 'extend', 'convert', 'change-terms'] as $action) {
            in_array($action, $buttons, true)
                ? $page->assertSeeHtml('data-test="'.$action.'-button"')
                : $page->assertDontSeeHtml('data-test="'.$action.'-button"');
        }
    })->with([
        'owner' => ['owner', ['release']],
        'admin' => ['admin', ['release', 'extend', 'convert', 'change-terms']],
    ]);

    it('offers no action on a reservation past its deadline, shown as expired', function () {
        $reservation = Reservation::factory()->pastDeadline()->create();
        $page = reservationPage(User::factory()->admin()->create(), $reservation)->assertSee('Vencida');

        foreach (['release', 'extend', 'convert', 'change-terms'] as $action) {
            $page->assertDontSeeHtml('data-test="'.$action.'-button"');
        }
    });

    it('releases, extends, changes the terms and converts, and shows each in the history', function () {
        $admin = User::factory()->admin()->create();
        $reservation = currentPageReservation();
        $before = $reservation->expires_at->copy();

        $page = reservationPage($admin, $reservation);

        $page->call('startAction', 'extend')
            ->set('days', '2')
            ->assertSee(__('New deadline: :date at the end of the day.', ['date' => Format::date(ReservationDeadline::for($before, 2))]))
            ->set('note', 'Prórroga pedida por el cliente.')
            ->call('extend')
            ->assertHasNoErrors();

        $page->call('startAction', 'change-terms')
            ->set('agreed_price', '118.000.000')
            ->set('note', 'Descuento negociado.')
            ->call('changeTerms')
            ->assertHasNoErrors();

        $page->call('startAction', 'convert')
            ->set('note', 'Firmó la promesa.')
            ->call('convert')
            ->assertHasNoErrors()
            ->assertSee('Convertida en venta')
            ->assertSee('Precio acordado: '.Format::money(120_000_000).' → '.Format::money(118_000_000))
            ->assertSee(trans_choice('Deadline: :before → :after (:count more day)|Deadline: :before → :after (:count more days)', 2, [
                'before' => Format::date($before),
                'after' => Format::date(ReservationDeadline::for($before, 2)),
                'count' => 2,
            ]))
            ->assertSee('Prórroga pedida por el cliente.')
            ->assertDontSeeHtml('data-test="convert-button"');

        expect($reservation->fresh())->status->toBe(ReservationStatus::Converted)->agreed_price->toBe(118_000_000)
            ->and($reservation->unit->fresh()?->status)->toBe(UnitStatus::Sold)
            ->and($reservation->events()->pluck('event')->all())->toBe([
                ReservationEventType::Created,
                ReservationEventType::Extended,
                ReservationEventType::TermsChanged,
                ReservationEventType::Converted,
            ]);
    });

    it('lets the owner release from the page', function () {
        $reservation = currentPageReservation();

        reservationPage($reservation->user, $reservation)
            ->call('startAction', 'release')
            ->set('note', 'El cliente desistió.')
            ->call('release')
            ->assertHasNoErrors()
            ->assertSee('Liberada');

        expect($reservation->fresh()?->status)->toBe(ReservationStatus::Released);
    });

    it('refuses an action the person may not use, even called directly', function (string $action) {
        $reservation = currentPageReservation();

        reservationPage($reservation->user, $reservation)
            ->set('note', 'Nota')
            ->set('days', '2')
            ->call($action)
            ->assertForbidden();

        expect($reservation->fresh()?->status)->toBe(ReservationStatus::Active);
    })->with(['extend', 'convert', 'changeTerms']);

    it('runs each action outside any transaction of the page, locking the unit first', function (string $action) {
        $reservation = currentPageReservation();
        $page = reservationPage(User::factory()->admin()->create(), $reservation)
            ->call('startAction', $action === 'changeTerms' ? 'change-terms' : $action)
            ->set('note', 'Nota de prueba')
            ->set('days', '2')
            ->set('agreed_price', '118.000.000');
        $baseLevel = DB::transactionLevel();

        expectUnitLockedFirst(queriesDuring(fn () => $page->call($action)->assertHasNoErrors()), $baseLevel);
    })->with(['release', 'extend', 'convert', 'changeTerms']);
});

/**
 * A current reservation made through the real action, so that it has its
 * "created" event.
 */
function currentPageReservation(): Reservation
{
    return reserve(reservableUnit(), User::factory()->advisor()->create());
}
