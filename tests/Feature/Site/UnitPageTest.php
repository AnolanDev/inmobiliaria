<?php

use App\Models\Advisor;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\Unit;
use App\Support\Format;
use App\Support\InstallmentPlan;

/*
 * The public unit page (/proyectos/{slug}/unidades/{id}): the plan in three
 * steps only for an available unit, the price only for available and
 * reserved ones, and "Separar por WhatsApp" with the project's advisor.
 */

function publicUnitPage(Unit $unit): string
{
    return test()->get(route('site.unit', ['slug' => $unit->project->slug, 'unit' => $unit->id]))->assertOk()->getContent();
}

function planProject(): Project
{
    return catalogProject([
        'name' => 'Valle Inventado',
        'reservation_amount' => 2_000_000,
        'down_payment_percent' => 30,
        'down_payment_installments' => 6,
        'balance_installments' => 36,
    ]);
}

it('shows an available unit with its value per m², its price and the plan of InstallmentPlan', function () {
    $unit = Unit::factory()->for(planProject())->create(['code' => 'A-07', 'area_m2' => '212.35', 'price_per_m2' => 180_000]);
    $plan = InstallmentPlan::for($unit->price, 2_000_000, 30, 6, 36);

    $html = publicUnitPage($unit);

    expect($html)
        ->toContain('A-07')
        ->toContain('Disponible')
        ->toContain('212,35 m²')
        ->toContain('$ 180.000')
        ->toContain(Format::money($unit->price))
        ->toContain('Su plan de pagos')
        ->toContain(Format::money($plan->reservation))
        ->toContain(e(Format::installments($plan->downPaymentInstallments)))
        ->toContain(e(Format::installments($plan->balanceInstallments)))
        ->toContain('Valores informativos, sujetos a disponibilidad. No constituyen una promesa de compraventa.');
});

it('treats a unit whose reservation passed its deadline as available', function () {
    $unit = Unit::factory()->for(planProject())->create();
    Reservation::factory()->for($unit)->pastDeadline()->create();

    expect(publicUnitPage($unit))->toContain('Su plan de pagos')->toContain('Disponible');
});

it('shows a reserved unit with its price but without a plan', function () {
    $unit = Unit::factory()->for(planProject())->create();
    Reservation::factory()->for($unit)->create();

    expect(publicUnitPage($unit))
        ->toContain('Separado')
        ->toContain(Format::money($unit->price))
        ->toContain('Pregunte por otras unidades del proyecto.')
        ->not->toContain('Su plan de pagos')
        ->not->toContain('Separar por WhatsApp');
});

it('shows a sold or blocked unit without price or plan', function (string $state, string $label) {
    $unit = Unit::factory()->for(planProject())->{$state}()->create(['area_m2' => '1000.00', 'price_per_m2' => 65_000]);

    expect(publicUnitPage($unit))
        ->toContain($label)
        ->not->toContain('$ 65.000.000')
        ->not->toContain('$ 65.000')
        ->not->toContain('Su plan de pagos');
})->with([
    'sold' => ['sold', 'Vendido'],
    'blocked' => ['blocked', 'No disponible'],
]);

it('reserves on WhatsApp with the first advisor of the project who has WhatsApp', function () {
    $project = planProject();
    $unit = Unit::factory()->for($project)->create(['code' => 'A-07']);
    $withoutWhatsApp = Advisor::factory()->public()->create(['whatsapp' => null]);
    $withWhatsApp = Advisor::factory()->public()->create(['whatsapp' => '+573004445566']);
    $project->advisors()->attach([$withoutWhatsApp->id => ['sort_order' => 1], $withWhatsApp->id => ['sort_order' => 2]]);

    $html = publicUnitPage($unit);
    $link = 'https://wa.me/573004445566?text='.rawurlencode('Hola, quiero separar la unidad A-07 del proyecto Valle Inventado.');

    expect($html)
        ->toContain('Separar por WhatsApp')
        ->toContain('Quiero que me contacten')
        ->toContain('href="'.e($link).'"');
});

it('answers 404 for a unit of another project or of a draft', function () {
    $unit = Unit::factory()->for(planProject())->create();
    $other = catalogProject();
    $draft = Project::factory()->create(['municipality_id' => catalogMunicipality()->id]);
    $draftUnit = Unit::factory()->for($draft)->create();

    $this->get(route('site.unit', ['slug' => $other->slug, 'unit' => $unit->id]))->assertNotFound();
    $this->get(route('site.unit', ['slug' => $draft->slug, 'unit' => $draftUnit->id]))->assertNotFound();
    $this->get(route('site.unit', ['slug' => $unit->project->slug, 'unit' => 999999999]))->assertNotFound();
});

it('reads the project and the unit with their public columns only', function () {
    $project = planProject();
    $project->forceFill(['reservation_days' => 13])->save();
    $unit = Unit::factory()->for($project)->customPrice(123_000)->create();

    $response = $this->get(route('site.unit', ['slug' => $project->slug, 'unit' => $unit->id]))->assertOk();

    expect(array_keys($response->viewData('project')->getAttributes()))->toEqualCanonicalizing(Project::PUBLIC_COLUMNS)
        ->and(array_keys($response->viewData('unit')->getAttributes()))->toEqualCanonicalizing([...Unit::PUBLIC_COLUMNS, 'is_reserved'])
        ->and($response->getContent())->not->toContain('personalizado');
});

it('escapes the code and the description of the unit', function () {
    $unit = Unit::factory()->for(planProject())->create(['code' => '<b>X-1</b>', 'description' => '<script>alert(1)</script>']);

    expect(publicUnitPage($unit))
        ->not->toContain('<b>X-1</b>')
        ->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;b&gt;X-1&lt;/b&gt;')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});
