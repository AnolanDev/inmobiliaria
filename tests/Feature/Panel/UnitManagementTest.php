<?php

use App\Actions\Units\LockUnit;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\UnitCorrection;
use App\Models\UnitEvent;
use App\Models\UnitPriceChange;
use App\Models\User;
use App\Support\Format;
use App\Support\InstallmentPlan;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function unitForm(User $actor, Project|Unit $subject): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.units.form', [$subject instanceof Unit ? 'unit' : 'project' => $subject]);
}

function unitPage(User $actor, Unit $unit): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.units.show', ['unit' => $unit]);
}

function projectWithReference(?int $pricePerM2 = 350_000): Project
{
    return Project::factory()->create(['reference_price_per_m2' => $pricePerM2]);
}

/**
 * A unit created through the form, so it has its first history rows.
 *
 * @param  array<string, string>  $values
 */
function createUnitThroughForm(User $admin, Project $project, array $values = []): Unit
{
    $form = unitForm($admin, $project);

    foreach (array_merge(['code' => 'A-01', 'type' => 'lot', 'area_m2' => '212,35'], $values) as $property => $value) {
        $form->set($property, $value);
    }

    $form->call('save')->assertHasNoErrors();

    return Unit::query()->where('project_id', $project->id)->where('code', $values['code'] ?? 'A-01')->sole();
}

describe('access', function () {
    it('sends guests to the login page', function (string $route, string $parameter) {
        $unit = Unit::factory()->create();
        $parameters = [$parameter => $parameter === 'unit' ? $unit : $unit->project];

        $this->get(route($route, $parameters))->assertRedirect(route('login'));
    })->with([
        'list' => ['units.index', 'project'],
        'create' => ['units.create', 'project'],
        'load' => ['units.import', 'project'],
        'show' => ['units.show', 'unit'],
        'edit' => ['units.edit', 'unit'],
    ]);

    it('lets every role see the units of a project and a unit', function (string $role) {
        $unit = Unit::factory()->create(['code' => 'LOTE-77']);
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)->get(route('units.index', $unit->project))->assertOk()->assertSee('LOTE-77');
        $this->actingAs($user)->get(route('units.show', $unit))->assertOk()->assertSee('LOTE-77');
        $this->actingAs($user)->get(route('projects.show', $unit->project))->assertOk()->assertSee('data-test="project-units"', escape: false);
    })->with(['admin', 'editor', 'advisor']);

    it('lets only administrators create and load units', function (string $role, bool $allowed) {
        $project = projectWithReference();
        $user = User::factory()->{$role}()->create();

        $create = $this->actingAs($user)->get(route('units.create', $project));
        $import = $this->actingAs($user)->get(route('units.import', $project));
        $list = $this->actingAs($user)->get(route('units.index', $project));

        if ($allowed) {
            $create->assertOk();
            $import->assertOk();
            $list->assertSee('data-test="new-unit-button"', escape: false)->assertSee('data-test="import-units-button"', escape: false);
        } else {
            $create->assertForbidden();
            $import->assertForbidden();
            $list->assertDontSee('data-test="new-unit-button"', escape: false)->assertDontSee('data-test="import-units-button"', escape: false);
        }
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);

    it('lets administrators and editors open the edit page, not advisors', function (string $role, bool $allowed) {
        $unit = Unit::factory()->create();

        $response = $this->actingAs(User::factory()->{$role}()->create())->get(route('units.edit', $unit));

        $allowed ? $response->assertOk() : $response->assertForbidden();
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', true],
        'advisor' => ['advisor', false],
    ]);

    it('forbids every unit action to advisors', function () {
        $advisor = User::factory()->advisor()->create();
        $unit = Unit::factory()->for(projectWithReference())->customPrice(400_000)->create();

        unitForm($advisor, $unit->project)->assertForbidden();
        unitForm($advisor, $unit)->assertForbidden();
        unitPage($advisor, $unit)->call('startStatusChange', 'blocked')->assertForbidden();
        unitPage($advisor, $unit)->set('targetStatus', 'blocked')->set('note', 'Sin permiso')->call('changeStatus')->assertForbidden();
        unitPage($advisor, $unit)->set('note', 'Sin permiso')->call('resetPricePerM2')->assertForbidden();

        expect($unit->fresh()?->status)->toBe(UnitStatus::Available)
            ->and($unit->fresh()?->price_per_m2)->toBe(400_000);
    });

    it('shows the status buttons only to administrators', function (string $role, bool $visible) {
        $unit = Unit::factory()->create();

        $response = $this->actingAs(User::factory()->{$role}()->create())->get(route('units.show', $unit));

        $visible
            ? $response->assertSee('data-test="block-unit-button"', escape: false)
            : $response->assertDontSee('data-test="block-unit-button"', escape: false);
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);
});

describe('creating', function () {
    it('takes the project reference value when none is typed', function () {
        $admin = User::factory()->admin()->create();
        $unit = createUnitThroughForm($admin, projectWithReference(350_000), ['description' => 'Lote con vista al lago']);

        expect($unit->price_per_m2)->toBe(350_000)
            ->and($unit->price_per_m2_is_custom)->toBeFalse()
            ->and($unit->price)->toBe(74_323_000)
            ->and($unit->area_m2)->toBe('212.35')
            ->and($unit->type)->toBe(UnitType::Lot)
            ->and($unit->status)->toBe(UnitStatus::Available)
            ->and($unit->description)->toBe('Lote con vista al lago');

        $event = $unit->events()->sole();
        $price = $unit->priceChanges()->sole();

        expect($event->from_status)->toBeNull()
            ->and($event->to_status)->toBe(UnitStatus::Available)
            ->and($event->user_id)->toBe($admin->id)
            ->and($price->source)->toBe(UnitPriceChange::SOURCE_CREATED)
            ->and($price->price_after)->toBe(74_323_000)
            ->and($price->price_before)->toBeNull();
    });

    it('marks a typed value different from the reference as custom', function (string $typed, int $stored, bool $custom) {
        $unit = createUnitThroughForm(User::factory()->admin()->create(), projectWithReference(350_000), ['price_per_m2' => $typed]);

        expect($unit->price_per_m2)->toBe($stored)
            ->and($unit->price_per_m2_is_custom)->toBe($custom);
    })->with([
        'another value' => ['420.000', 420_000, true],
        'the reference, typed' => ['350000', 350_000, false],
    ]);

    it('asks for a value when the project has no reference', function () {
        $project = projectWithReference(null);

        // Messages with ":" are compared through errors(): assertHasErrors would read them as "rule:parameters".
        $form = unitForm(User::factory()->admin()->create(), $project)
            ->set('code', 'A-01')->set('type', 'lot')->set('area_m2', '100')
            ->call('save')
            ->assertHasErrors(['price_per_m2']);

        expect($form->errors()->first('price_per_m2'))->toBe(__('The project has no reference value per m²: write a value for this unit.'));

        $unit = createUnitThroughForm(User::factory()->admin()->create(), $project, ['area_m2' => '100', 'price_per_m2' => '200.000']);

        expect($unit->price)->toBe(20_000_000)
            ->and($unit->price_per_m2_is_custom)->toBeTrue();
    });

    it('can create a blocked unit', function () {
        $unit = createUnitThroughForm(User::factory()->admin()->create(), projectWithReference(), ['status' => 'blocked']);

        expect($unit->status)->toBe(UnitStatus::Blocked)
            ->and($unit->events()->sole()->to_status)->toBe(UnitStatus::Blocked);
    });

    it('previews the price while typing', function () {
        unitForm(User::factory()->admin()->create(), projectWithReference(350_000))
            ->set('area_m2', '212,35')
            ->assertSet('price', 74_323_000)
            ->set('price_per_m2', '400.000')
            ->assertSet('price', 84_940_000)
            ->set('area_m2', 'doce')
            ->assertSet('price', null);
    });

    it('rejects invalid fields', function (string $field, string $value) {
        // The lowest value per m², so that the smallest area rounds to $ 0.
        $project = projectWithReference(1_000);
        Unit::factory()->for($project)->create(['code' => 'A-01']);

        unitForm(User::factory()->admin()->create(), $project)
            ->set('code', 'B-01')->set('type', 'lot')->set('area_m2', '100')
            ->set($field, $value)
            ->call('save')
            ->assertHasErrors([$field === 'area_m2' && $value === '0,01' ? 'price_per_m2' : $field]);

        expect($project->units()->count())->toBe(1);
    })->with([
        'repeated code, other case' => ['code', 'a-01'],
        'code with symbols' => ['code', 'A/01'],
        'unknown type' => ['type', 'warehouse'],
        'area with three decimals' => ['area_m2', '212,355'],
        'area of 0' => ['area_m2', '0'],
        'value with decimals' => ['price_per_m2', '350.000,50'],
        'value under $ 1.000' => ['price_per_m2', '999'],
        'price rounding to $ 0' => ['area_m2', '0,01'],
        'sold on creation' => ['status', 'sold'],
    ]);
});

describe('editing', function () {
    it('lets editors change only the description', function () {
        $unit = Unit::factory()->create(['code' => 'A-01', 'area_m2' => '100.00', 'price_per_m2' => 300_000]);

        unitForm(User::factory()->editor()->create(), $unit)
            ->assertDontSeeHtml('data-test="unit-details"')
            ->set('description', 'Lote plano con árboles')
            ->set('code', 'Z-99')
            ->set('area_m2', '500')
            ->set('price_per_m2', '1.000')
            ->set('note', 'Intento')
            ->call('save')
            ->assertHasNoErrors();

        $unit->refresh();

        expect($unit->description)->toBe('Lote plano con árboles')
            ->and($unit->code)->toBe('A-01')
            ->and($unit->area_m2)->toBe('100.00')
            ->and($unit->price)->toBe(30_000_000)
            ->and($unit->priceChanges()->count())->toBe(0)
            ->and($unit->corrections()->count())->toBe(0);
    });

    it('recalculates the price when the area changes and records it', function () {
        $admin = User::factory()->admin()->create();
        $unit = createUnitThroughForm($admin, projectWithReference(350_000), ['area_m2' => '200']);

        unitForm($admin, $unit)
            ->set('area_m2', '212,35')
            ->set('note', 'Plano topográfico actualizado')
            ->call('save')
            ->assertHasNoErrors();

        $unit->refresh();
        $change = $unit->priceChanges()->where('source', UnitPriceChange::SOURCE_EDIT)->sole();

        expect($unit->price)->toBe(74_323_000)
            ->and($unit->price_per_m2_is_custom)->toBeFalse()
            ->and($change->area_m2_before)->toBe('200.00')
            ->and($change->area_m2_after)->toBe('212.35')
            ->and($change->price_before)->toBe(70_000_000)
            ->and($change->price_after)->toBe(74_323_000)
            ->and($change->note)->toBe('Plano topográfico actualizado')
            ->and($change->user_id)->toBe($admin->id);
    });

    it('marks the unit as custom when the administrator types another value', function () {
        $admin = User::factory()->admin()->create();
        $unit = createUnitThroughForm($admin, projectWithReference(350_000), ['area_m2' => '100']);

        unitForm($admin, $unit)->set('price_per_m2', '420.000')->set('note', 'Lote esquinero')->call('save')->assertHasNoErrors();

        $unit->refresh();
        $change = $unit->priceChanges()->where('source', UnitPriceChange::SOURCE_EDIT)->sole();

        expect($unit->price_per_m2_is_custom)->toBeTrue()
            ->and($unit->price)->toBe(42_000_000)
            ->and($change->custom_before)->toBeFalse()
            ->and($change->custom_after)->toBeTrue();
    });

    it('records code and type corrections', function () {
        $admin = User::factory()->admin()->create();
        $unit = createUnitThroughForm($admin, projectWithReference(), ['code' => 'A-1']);

        unitForm($admin, $unit)
            ->set('code', 'A-01')
            ->set('type', 'house')
            ->set('note', 'Código y tipo mal escritos en el plano')
            ->call('save')
            ->assertHasNoErrors();

        $corrections = $unit->corrections()->orderBy('id')->get();

        expect($unit->fresh()?->code)->toBe('A-01')
            ->and($unit->fresh()?->type)->toBe(UnitType::House)
            ->and($corrections->map(fn (UnitCorrection $correction) => [$correction->field, $correction->old_value, $correction->new_value])->all())
            ->toBe([['code', 'A-1', 'A-01'], ['type', 'lot', 'house']])
            ->and($corrections->pluck('note')->unique()->values()->all())->toBe(['Código y tipo mal escritos en el plano'])
            ->and($unit->priceChanges()->where('source', UnitPriceChange::SOURCE_EDIT)->count())->toBe(0);
    });

    it('requires a note for a correction, not for the description', function () {
        $admin = User::factory()->admin()->create();
        $unit = createUnitThroughForm($admin, projectWithReference(), ['area_m2' => '100']);

        unitForm($admin, $unit)->set('area_m2', '120')->call('save')
            ->assertHasErrors(['note' => __('Write why the code, type, area or value per m² changes.')]);
        unitForm($admin, $unit)->set('description', 'Esquinero')->call('save')->assertHasNoErrors();

        expect($unit->fresh()?->area_m2)->toBe('100.00')
            ->and($unit->fresh()?->description)->toBe('Esquinero');
    });

    it('keeps the code, type, area and price of a sold unit', function () {
        $unit = Unit::factory()->sold()->create(['code' => 'A-01', 'area_m2' => '100.00', 'price_per_m2' => 300_000]);

        unitForm(User::factory()->admin()->create(), $unit)
            ->assertDontSeeHtml('data-test="unit-details"')
            ->set('area_m2', '120')
            ->set('code', 'A-02')
            ->set('note', 'Intento')
            ->call('save')
            ->assertHasErrors(['unit' => __('A sold unit keeps its code, type, area and price.')]);

        expect($unit->fresh()?->area_m2)->toBe('100.00')
            ->and($unit->fresh()?->code)->toBe('A-01');

        unitForm(User::factory()->admin()->create(), $unit)->set('description', 'Vendida en feria')->call('save')->assertHasNoErrors();
        expect($unit->fresh()?->description)->toBe('Vendida en feria');
    });

    it('does not reprice existing units when the reference value changes', function () {
        $admin = User::factory()->admin()->create();
        $project = projectWithReference(350_000);
        $unit = createUnitThroughForm($admin, $project);

        Livewire::actingAs($admin)->test('pages::panel.projects.form', ['project' => $project])->set('reference_price_per_m2', '400.000')->call('save')->assertHasNoErrors();

        expect($project->fresh()?->reference_price_per_m2)->toBe(400_000)
            ->and($unit->fresh()?->price_per_m2)->toBe(350_000)
            ->and($unit->fresh()?->price)->toBe(74_323_000)
            ->and($unit->priceChanges()->count())->toBe(1);
    });
});

describe('status', function () {
    it('blocks, unblocks and sells with a note in the history', function () {
        $admin = User::factory()->admin()->create();
        $unit = createUnitThroughForm($admin, projectWithReference());

        unitPage($admin, $unit)
            ->call('startStatusChange', 'blocked')
            ->set('note', 'Creada por error')
            ->call('changeStatus')
            ->assertHasNoErrors()
            ->assertSet('shownStatus', 'blocked')
            ->call('startStatusChange', 'available')
            ->set('note', 'Era correcta')
            ->call('changeStatus')
            ->call('startStatusChange', 'sold')
            ->set('note', 'Venta de contado en la oficina')
            ->call('changeStatus')
            ->assertHasNoErrors();

        $events = $unit->events()->orderBy('id')->get();

        expect($unit->fresh()?->status)->toBe(UnitStatus::Sold)
            ->and($events->map(fn (UnitEvent $event) => [$event->from_status?->value, $event->to_status->value, $event->note])->all())
            ->toBe([
                [null, 'available', __('Created from the panel')],
                ['available', 'blocked', 'Creada por error'],
                ['blocked', 'available', 'Era correcta'],
                ['available', 'sold', 'Venta de contado en la oficina'],
            ]);
    });

    it('requires a note', function () {
        $unit = Unit::factory()->create();

        unitPage(User::factory()->admin()->create(), $unit)
            ->call('startStatusChange', 'blocked')
            ->set('note', '   ')
            ->call('changeStatus')
            ->assertHasErrors(['note']);

        expect($unit->fresh()?->status)->toBe(UnitStatus::Available)
            ->and($unit->events()->count())->toBe(0);
    });

    it('refuses changes that are not allowed', function (string $factoryState, string $target) {
        $unit = Unit::factory()->{$factoryState}()->create();
        $before = $unit->status;

        unitPage(User::factory()->admin()->create(), $unit)
            ->set('targetStatus', $target)
            ->set('note', 'Intento')
            ->call('changeStatus')
            ->assertHasErrors(['unit']);

        expect($unit->fresh()?->status)->toBe($before);
    })->with([
        'a sold unit back to available' => ['sold', 'available'],
        'a sold unit to blocked' => ['sold', 'blocked'],
        'a blocked unit sold directly' => ['blocked', 'sold'],
    ]);

    it('refuses a change when the unit changed in the meantime', function () {
        $unit = Unit::factory()->create();
        $page = unitPage(User::factory()->admin()->create(), $unit)->call('startStatusChange', 'sold');

        Unit::query()->whereKey($unit->id)->update(['status' => UnitStatus::Blocked]);

        $page->set('note', 'Venta')->call('changeStatus')->assertHasErrors(['unit']);

        expect($page->errors()->first('unit'))->toBe(__('The unit changed in the meantime: it is now :status. Reload the page.', ['status' => mb_strtolower(UnitStatus::Blocked->label())]))
            ->and($unit->fresh()?->status)->toBe(UnitStatus::Blocked)
            ->and($unit->events()->count())->toBe(0);
    });

    it('answers at once when someone else holds the unit', function () {
        $busy = new PDOException('Lock wait timeout exceeded; try restarting transaction');
        $busy->errorInfo = ['HY000', 1205, 'Lock wait timeout exceeded; try restarting transaction'];
        $other = new PDOException('Server has gone away');
        $other->errorInfo = ['HY000', 2006, 'Server has gone away'];

        $translated = LockUnit::translate(new QueryException('mysql', 'select 1', [], $busy));

        expect($translated)->toBeInstanceOf(ValidationException::class)
            ->and($translated->getMessage())->toBe(__('Someone else is changing this unit right now. Try again in a few seconds.'))
            ->and(LockUnit::translate(new QueryException('mysql', 'select 1', [], $other)))->toBeInstanceOf(QueryException::class);
    });
});

describe('returning to the reference value', function () {
    it('removes the custom mark, recalculates and records it', function () {
        $admin = User::factory()->admin()->create();
        $unit = createUnitThroughForm($admin, projectWithReference(350_000), ['price_per_m2' => '420.000']);

        unitPage($admin, $unit)
            ->assertSeeHtml('data-test="reset-price-button"')
            ->set('note', 'Se pactó el valor general')
            ->call('resetPricePerM2')
            ->assertHasNoErrors();

        $unit->refresh();
        $change = $unit->priceChanges()->where('source', UnitPriceChange::SOURCE_EDIT)->sole();

        expect($unit->price_per_m2)->toBe(350_000)
            ->and($unit->price_per_m2_is_custom)->toBeFalse()
            ->and($unit->price)->toBe(74_323_000)
            ->and($change->price_per_m2_before)->toBe(420_000)
            ->and($change->custom_before)->toBeTrue()
            ->and($change->custom_after)->toBeFalse()
            ->and($change->note)->toBe('Se pactó el valor general');
    });

    it('is refused without a note, for sold units and without a reference', function (string $case) {
        $project = projectWithReference($case === 'no reference' ? null : 350_000);
        $unit = Unit::factory()->for($project)->customPrice(420_000)
            ->state(['status' => $case === 'sold' ? UnitStatus::Sold : UnitStatus::Available])
            ->create();

        $page = unitPage(User::factory()->admin()->create(), $unit);

        if ($case !== 'no note') {
            $page->assertDontSeeHtml('data-test="reset-price-button"');
        }

        $page->set('note', $case === 'no note' ? '' : 'Intento')->call('resetPricePerM2')->assertHasErrors();

        expect($unit->fresh()?->price_per_m2)->toBe(420_000)
            ->and($unit->fresh()?->price_per_m2_is_custom)->toBeTrue()
            ->and($unit->priceChanges()->count())->toBe(0);
    })->with(['no note', 'sold', 'no reference']);

    it('is refused for a unit that already uses the reference', function () {
        $unit = Unit::factory()->for(projectWithReference(350_000))->create(['price_per_m2' => 350_000]);

        $page = unitPage(User::factory()->admin()->create(), $unit)
            ->assertDontSeeHtml('data-test="reset-price-button"')
            ->set('note', 'Intento')
            ->call('resetPricePerM2')
            ->assertHasErrors(['unit']);

        expect($page->errors()->first('unit'))->toBe(__('The unit already uses the reference value.'))
            ->and($unit->priceChanges()->count())->toBe(0);
    });

    it('shows the custom mark only to administrators', function (string $role, bool $visible) {
        $unit = Unit::factory()->for(projectWithReference(350_000))->customPrice(420_000)->create();
        $user = User::factory()->{$role}()->create();

        $page = $this->actingAs($user)->get(route('units.show', $unit));
        $list = $this->actingAs($user)->get(route('units.index', $unit->project));

        if ($visible) {
            $page->assertSee('data-test="custom-price-badge"', escape: false);
            $list->assertSee(__('Custom'));
        } else {
            $page->assertDontSee('data-test="custom-price-badge"', escape: false);
            $list->assertDontSee(__('Custom'));
        }
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);

    it('is only for administrators', function () {
        $unit = Unit::factory()->for(projectWithReference())->customPrice(420_000)->create();

        unitPage(User::factory()->editor()->create(), $unit)
            ->assertDontSeeHtml('data-test="reset-price-button"')
            ->set('note', 'Intento')
            ->call('resetPricePerM2')
            ->assertForbidden();

        expect($unit->fresh()?->price_per_m2)->toBe(420_000);
    });
});

describe('applying the reference value to the units', function () {
    it('changes only available units that follow the reference, after a preview', function () {
        $admin = User::factory()->admin()->create();
        $project = projectWithReference(300_000);
        $follows = Unit::factory()->for($project)->create(['code' => 'A-01', 'area_m2' => '100.00', 'price_per_m2' => 300_000]);
        $custom = Unit::factory()->for($project)->customPrice(420_000)->create(['code' => 'A-02', 'area_m2' => '100.00']);
        $blocked = Unit::factory()->for($project)->blocked()->create(['code' => 'A-03', 'area_m2' => '100.00', 'price_per_m2' => 300_000]);
        $sold = Unit::factory()->for($project)->sold()->create(['code' => 'A-04', 'area_m2' => '100.00', 'price_per_m2' => 300_000]);
        $otherProject = Unit::factory()->create(['price_per_m2' => 300_000]);

        $project->forceFill(['reference_price_per_m2' => 350_000])->save();

        Livewire::actingAs($admin)->test('pages::panel.projects.show', ['project' => $project])
            ->call('previewReferencePrice')
            ->assertSet('referencePricePreview.count', 1)
            ->assertSet('referencePricePreview.total_before', 30_000_000)
            ->assertSet('referencePricePreview.total_after', 35_000_000)
            ->call('applyReferencePrice');

        $change = $follows->priceChanges()->sole();

        expect($follows->fresh()?->price)->toBe(35_000_000)
            ->and($follows->fresh()?->price_per_m2_is_custom)->toBeFalse()
            ->and($change->source)->toBe(UnitPriceChange::SOURCE_REFERENCE_UPDATE)
            ->and($change->price_before)->toBe(30_000_000)
            ->and($change->user_id)->toBe($admin->id)
            ->and($custom->fresh()?->price_per_m2)->toBe(420_000)
            ->and($blocked->fresh()?->price_per_m2)->toBe(300_000)
            ->and($sold->fresh()?->price_per_m2)->toBe(300_000)
            ->and($otherProject->fresh()?->price_per_m2)->toBe(300_000)
            ->and(UnitPriceChange::query()->count())->toBe(1);
    });

    it('does not show the reference value in the history every role sees', function () {
        $admin = User::factory()->admin()->create();
        $project = projectWithReference(300_000);
        $unit = Unit::factory()->for($project)->create(['area_m2' => '100.00', 'price_per_m2' => 300_000]);
        $project->forceFill(['reference_price_per_m2' => 357_000])->save();

        Livewire::actingAs($admin)->test('pages::panel.projects.show', ['project' => $project])
            ->call('previewReferencePrice')
            ->call('applyReferencePrice');

        $this->actingAs(User::factory()->advisor()->create())
            ->get(route('units.show', $unit))
            ->assertOk()
            ->assertSee(__('New general value per m² applied'))
            ->assertDontSee(__('Reference value per m²'));
    });

    it('refuses to apply a reference value other than the one previewed', function () {
        $admin = User::factory()->admin()->create();
        $project = projectWithReference(300_000);
        $unit = Unit::factory()->for($project)->create(['price_per_m2' => 300_000]);
        $project->forceFill(['reference_price_per_m2' => 350_000])->save();

        $page = Livewire::actingAs($admin)->test('pages::panel.projects.show', ['project' => $project])
            ->call('previewReferencePrice');

        // Another administrator changes the reference before this one confirms.
        $project->forceFill(['reference_price_per_m2' => 360_000])->save();

        $page->call('applyReferencePrice');

        expect($unit->fresh()?->price_per_m2)->toBe(300_000)
            ->and($unit->priceChanges()->count())->toBe(0);
    });

    it('is only for administrators', function (string $role) {
        $project = projectWithReference(350_000);
        $unit = Unit::factory()->for($project)->create(['price_per_m2' => 300_000]);

        Livewire::actingAs(User::factory()->{$role}()->create())->test('pages::panel.projects.show', ['project' => $project])
            ->assertDontSeeHtml('data-test="apply-reference-price-button"')
            ->call('previewReferencePrice')
            ->assertForbidden();

        Livewire::actingAs(User::factory()->{$role}()->create())->test('pages::panel.projects.show', ['project' => $project])
            ->call('applyReferencePrice')
            ->assertForbidden();

        expect($unit->fresh()?->price_per_m2)->toBe(300_000);
    })->with(['editor', 'advisor']);
});

/**
 * @param  array<string, mixed>  $terms
 */
function unitWithTerms(array $terms = [], string $state = 'available'): Unit
{
    $project = Project::factory()->create(array_merge([
        'reservation_amount' => 5_000_000,
        'down_payment_percent' => 30,
        'down_payment_installments' => 6,
        'balance_installments' => 48,
    ], $terms));

    return Unit::factory()->for($project)->state(['status' => UnitStatus::from($state)])
        ->create(['area_m2' => '100.00', 'price_per_m2' => 1_000_000]);
}

describe('payment plan', function () {
    it('shows every role the plan for the unit price under the project terms', function (string $role) {
        $unit = unitWithTerms();
        $plan = InstallmentPlan::for(100_000_000, 5_000_000, 30, 6, 48);

        $this->actingAs(User::factory()->{$role}()->create())
            ->get(route('units.show', $unit))
            ->assertOk()
            ->assertSee(__('Payment plan'))
            ->assertSee(Format::money($plan->reservation))
            ->assertSee(__(':count × :amount and the last one of :last', ['count' => 5, 'amount' => Format::money($plan->downPaymentInstallments[0]), 'last' => Format::money($plan->downPaymentInstallments[5])]))
            ->assertSee(Format::money($plan->balance))
            ->assertSee(__(':count × :amount and the last one of :last', ['count' => 47, 'amount' => Format::money($plan->balanceInstallments[0]), 'last' => Format::money($plan->balanceInstallments[47])]))
            ->assertSeeInOrder([__('Total months'), '54']);

        expect($plan->downPaymentInstallments[0])->toBe(4_166_666)
            ->and($plan->balance)->toBe(70_000_000);
    })->with(['admin', 'editor', 'advisor']);

    it('reads "23 × $ X y la última de $ Y", or "24 × $ X" when all are equal', function () {
        unitPage(User::factory()->advisor()->create(), unitWithTerms())
            ->assertSee('5 × $ 4.166.666 y la última de $ 4.166.670')
            ->assertSee('47 × $ 1.458.333 y la última de $ 1.458.349');

        unitPage(User::factory()->advisor()->create(), unitWithTerms(['down_payment_installments' => 5, 'balance_installments' => 35]))
            ->assertSee('5 × $ 5.000.000')
            ->assertSee('35 × $ 2.000.000')
            ->assertDontSee('y la última de');
    });

    it('says when the reservation covers the whole down payment', function () {
        $unit = unitWithTerms(['reservation_amount' => 40_000_000]);

        unitPage(User::factory()->advisor()->create(), $unit)
            ->assertSee(__('Covered by the reservation'))
            ->assertSee(Format::money(60_000_000))
            ->assertSee(Format::money(10_000_000));
    });

    it('warns when the project terms are incomplete', function (string $missing) {
        $unit = unitWithTerms([$missing => null]);

        unitPage(User::factory()->advisor()->create(), $unit)
            ->assertSee(__('The project does not have complete sale terms yet.'))
            ->assertDontSeeHtml('data-test="plan-reservation"');
    })->with(['reservation_amount', 'down_payment_percent', 'down_payment_installments', 'balance_installments']);

    it('is not shown for a sold unit', function () {
        unitPage(User::factory()->admin()->create(), unitWithTerms(state: 'sold'))
            ->assertDontSeeHtml('data-test="payment-plan"')
            ->assertDontSee(__('Payment plan'));
    });

    it('follows the unit price after a correction', function () {
        $admin = User::factory()->admin()->create();
        $unit = unitWithTerms();

        unitForm($admin, $unit)->set('area_m2', '200')->set('note', 'Plano actualizado')->call('save')->assertHasNoErrors();

        unitPage($admin, $unit->fresh() ?? $unit)
            ->assertSee(Format::money(InstallmentPlan::for(200_000_000, 5_000_000, 30, 6, 48)->balance));
    });
});

describe('units with a current reservation', function () {
    it('cannot be blocked or sold directly, and the page offers neither', function (string $target) {
        $reservation = Reservation::factory()->create();
        $unit = $reservation->unit;

        unitPage(User::factory()->admin()->create(), $unit)
            ->assertDontSeeHtml('data-test="block-unit-button"')
            ->assertDontSeeHtml('data-test="sell-unit-button"')
            ->set('targetStatus', $target)
            ->set('note', 'Intento')
            ->call('changeStatus')
            ->assertHasErrors(['unit']);

        expect($unit->fresh()?->status)->toBe(UnitStatus::Available)
            ->and($unit->events()->count())->toBe(0);
    })->with(['blocked', 'sold']);

    it('can be blocked or sold directly once the reservation is past its deadline', function (string $target) {
        $unit = Reservation::factory()->pastDeadline()->create()->unit;

        unitPage(User::factory()->admin()->create(), $unit)
            ->set('targetStatus', $target)
            ->set('note', 'Cambio después del vencimiento')
            ->call('changeStatus')
            ->assertHasNoErrors();

        expect($unit->fresh()?->status->value)->toBe($target);
    })->with(['blocked', 'sold']);

    it('count as reserved, not available, in the project and the unit list, which can filter them', function () {
        $project = Project::factory()->create();
        $free = Unit::factory()->for($project)->create(['code' => 'L-01']);
        $reserved = Unit::factory()->for($project)->create(['code' => 'L-02']);
        $stale = Unit::factory()->for($project)->create(['code' => 'L-03']);
        Unit::factory()->for($project)->blocked()->create(['code' => 'L-04']);
        Reservation::factory()->create(['unit_id' => $reserved->id]);
        Reservation::factory()->pastDeadline()->create(['unit_id' => $stale->id]);
        $admin = User::factory()->admin()->create();
        $summary = '2 disponibles · 1 separadas · 1 bloqueadas · 0 vendidas';

        expect($project->unitCounts())->toBe(['available' => 2, 'reserved' => 1, 'blocked' => 1, 'sold' => 0]);

        Livewire::actingAs($admin)->test('pages::panel.projects.show', ['project' => $project])->assertSee($summary);

        $list = Livewire::actingAs($admin)->test('pages::panel.units.index', ['project' => $project])->assertSee($summary);

        expect($list->set('status', 'reserved')->instance()->units->pluck('code')->all())->toBe(['L-02'])
            ->and($list->set('status', 'available')->instance()->units->pluck('code')->all())->toBe(['L-01', 'L-03']);
    });

    it('show every role that they are reserved and until when, never the client', function (string $role) {
        $reservation = Reservation::factory()->create(['client_name' => 'Cliente Reservado Inventado']);
        $unit = $reservation->unit;

        unitPage(User::factory()->{$role}()->create(), $unit)
            ->assertSee(__('Reserved until :date', ['date' => Format::date($reservation->expires_at)]))
            ->assertDontSeeHtml('data-test="unit-status"')
            ->assertDontSee('Cliente Reservado Inventado');

        Livewire::actingAs(User::factory()->{$role}()->create())->test('pages::panel.units.index', ['project' => $unit->project])
            ->assertSeeHtml('data-test="unit-reserved-'.$unit->id.'"')
            ->assertDontSeeHtml('data-test="unit-status-'.$unit->id.'"')
            ->assertDontSee('Cliente Reservado Inventado');
    })->with(['admin', 'editor', 'advisor']);

    it('are left out when the new reference value is applied', function () {
        $project = projectWithReference(300_000);
        $free = Unit::factory()->for($project)->create(['code' => 'A-01', 'area_m2' => '100.00', 'price_per_m2' => 300_000]);
        $reserved = Unit::factory()->for($project)->create(['code' => 'A-02', 'area_m2' => '100.00', 'price_per_m2' => 300_000]);
        $stale = Unit::factory()->for($project)->create(['code' => 'A-03', 'area_m2' => '100.00', 'price_per_m2' => 300_000]);
        Reservation::factory()->create(['unit_id' => $reserved->id]);
        Reservation::factory()->pastDeadline()->create(['unit_id' => $stale->id]);
        $project->forceFill(['reference_price_per_m2' => 350_000])->save();

        Livewire::actingAs(User::factory()->admin()->create())->test('pages::panel.projects.show', ['project' => $project])
            ->call('previewReferencePrice')
            ->assertSet('referencePricePreview.count', 2)
            ->call('applyReferencePrice');

        expect($free->fresh()?->price)->toBe(35_000_000)
            ->and($stale->fresh()?->price)->toBe(35_000_000)
            ->and($reserved->fresh()?->price)->toBe(30_000_000)
            ->and($reserved->priceChanges()->count())->toBe(0);
    });

    // The race itself (a reservation committed while the action waits for the units' locks) is
    // covered by its plain read after the locks; a single connection cannot reproduce it.
    it('are left out by the action itself, not only by the preview', function () {
        $project = projectWithReference(300_000);
        $unit = Unit::factory()->for($project)->create(['area_m2' => '100.00', 'price_per_m2' => 300_000]);
        $project->forceFill(['reference_price_per_m2' => 350_000])->save();
        $page = Livewire::actingAs(User::factory()->admin()->create())->test('pages::panel.projects.show', ['project' => $project])
            ->call('previewReferencePrice')
            ->assertSet('referencePricePreview.count', 1);

        Reservation::factory()->create(['unit_id' => $unit->id]);
        $page->call('applyReferencePrice');

        expect($unit->fresh()?->price)->toBe(30_000_000);
    });
});
