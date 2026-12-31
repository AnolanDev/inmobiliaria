<?php

use App\Models\Advisor;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\ProjectPriceInclusion;
use App\Models\Reservation;
use App\Models\SiteSetting;
use App\Models\Unit;
use App\Support\Format;
use App\Support\InstallmentPlan;
use Illuminate\Support\Facades\DB;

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

/*
 * The unit page after design v2 (E5c-3): the price with its calculation,
 * the proportion bar of the plan, "¿Este es su lote?", "El precio incluye"
 * and the project's cover.
 */

/**
 * The stretches of the proportion bar as stretch => share (hundredths of a percent).
 *
 * @return array<string, int>
 */
function planBar(string $html): array
{
    preg_match_all('/data-share="(\d+)" data-test="plan-bar-([a-zA-Z]+)"/', $html, $matches, PREG_SET_ORDER);

    return collect($matches)->mapWithKeys(fn (array $match): array => [$match[2] => (int) $match[1]])->all();
}

it('shows the price with its calculation: area × value per m², rounded to the nearest thousand', function () {
    $unit = Unit::factory()->for(planProject())->create(['area_m2' => '212.35', 'price_per_m2' => 350_000]);

    $response = $this->get(route('site.unit', ['slug' => $unit->project->slug, 'unit' => $unit->id]))->assertOk();

    expect($unit->fresh()->price)->toBe(74_323_000);
    $response->assertSeeText('$ 74.323.000')
        ->assertSeeText('212,35 m² × $ 350.000 el m², redondeado al millar');
});

it('draws the plan as a bar of three stretches that add up to 100 %, matching InstallmentPlan', function (int $pricePerM2, array $shares) {
    $unit = Unit::factory()->for(planProject())->create(['area_m2' => '1000.00', 'price_per_m2' => $pricePerM2]);

    $html = publicUnitPage($unit);

    expect(planBar($html))->toBe($shares)
        ->and(array_sum(planBar($html)))->toBe(10_000)
        ->and($html)->toContain('Meses 1 a 6')->toContain('Meses 7 a 42');
})->with([
    // 100.000.000: reservation 2.000.000 (2 %), rest of the down payment 28.000.000 (28 %), balance 70.000.000.
    'exact' => [100_000, ['reservation' => 200, 'downPayment' => 2_800, 'balance' => 7_000]],
    // 33.333.000: the shares do not divide exactly; the missing hundredth goes to the largest remainder.
    'not exact' => [33_333, ['reservation' => 600, 'downPayment' => 2_400, 'balance' => 7_000]],
]);

it('leaves the stretch the reservation covers out of the bar', function () {
    $project = catalogProject(['reservation_amount' => 40_000_000, 'down_payment_percent' => 30, 'down_payment_installments' => 6, 'balance_installments' => 36]);
    $unit = Unit::factory()->for($project)->create(['area_m2' => '1000.00', 'price_per_m2' => 100_000]);

    expect(planBar(publicUnitPage($unit)))->toBe(['reservation' => 4_000, 'balance' => 6_000]);
});

it('shows no bar for a unit that is not available', function (string $state) {
    $unit = Unit::factory()->for(planProject())->{$state}()->create();

    expect(publicUnitPage($unit))->not->toContain('data-test="plan-bar"');
})->with(['sold', 'blocked']);

it('shows no bar for a reserved unit', function () {
    $unit = Unit::factory()->for(planProject())->create();
    Reservation::factory()->for($unit)->create();

    expect(publicUnitPage($unit))->not->toContain('data-test="plan-bar"');
});

it('asks "¿Este es su lote?" with the visit form of the unit and WhatsApp, and "Agendar visita" only with a published policy', function () {
    SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    $unit = Unit::factory()->for(planProject())->create();
    $url = route('site.unit', ['slug' => $unit->project->slug, 'unit' => $unit->id]);

    $this->get($url)->assertOk()
        ->assertSeeText('¿Este es su lote?')
        ->assertSee('data-test="reserve-on-whatsapp"', false)
        ->assertDontSee('data-test="visit-request"', false)
        ->assertDontSeeText(__('Schedule a visit'))
        ->assertSee('data-test="whatsapp-bar"', false);

    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();

    $this->get($url)->assertOk()
        ->assertSee('data-test="visit-request"', false)
        ->assertSee('data-test="mobile-bar-visit"', false)
        ->assertSee('data-test="header-visit"', false)
        ->assertSeeInOrder(['id="este-es-su-lote"', 'data-test="reserve-on-whatsapp"', 'id="agendar-visita"'], false);
});

it('shows what the price includes only with data', function () {
    $project = planProject();
    $unit = Unit::factory()->for($project)->create();

    expect(publicUnitPage($unit))->not->toContain('data-test="unit-price-inclusions"');

    ProjectPriceInclusion::query()->forceCreate(['project_id' => $project->id, 'label' => 'Mojones inventados', 'sort_order' => 1]);

    expect(publicUnitPage($unit))->toContain('data-test="unit-price-inclusions"')->toContain('Mojones inventados');
});

it('shows the project\'s cover, and no photo without one', function () {
    $unit = Unit::factory()->for(planProject())->create();
    $cover = $unit->project->cover()->sole();
    $withoutCover = Project::factory()->create(['municipality_id' => catalogMunicipality()->id, 'published_at' => now()]);
    $unitWithoutCover = Unit::factory()->for($withoutCover)->create();

    expect(publicUnitPage($unit))->toContain('data-test="unit-hero"')->toContain('data-test="unit-banner"')->toContain($cover->webUrl())
        ->and(publicUnitPage($unitWithoutCover))->not->toContain('data-test="unit-hero"')->not->toContain('data-test="unit-banner"');
});

it('runs the same number of queries with few price lines and advisors as with many', function () {
    $queriesFor = function (int $size): int {
        $project = planProject();
        $unit = Unit::factory()->for($project)->create();

        foreach (range(1, $size) as $position) {
            ProjectPriceInclusion::query()->forceCreate(['project_id' => $project->id, 'label' => "Línea {$position} inventada", 'sort_order' => $position]);
            $project->advisors()->attach(Advisor::factory()->public()->create()->id, ['sort_order' => $position]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('site.unit', ['slug' => $project->slug, 'unit' => $unit->id]))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($queriesFor(1))->toBe($queriesFor(8));
});

it('names in "¿Este es su lote?" only the channels there are, and leaves the block out without any', function (bool $policy, bool $whatsapp, string $state, ?string $text) {
    if ($policy) {
        PrivacyPolicy::factory()->published()->create();
    }
    if ($whatsapp) {
        SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    }
    $factory = Unit::factory()->for(planProject());
    $unit = ($state === 'sold' ? $factory->sold() : $factory)->create();

    $html = publicUnitPage($unit);

    if ($text === null) {
        expect($html)->not->toContain('data-test="your-lot"')->not->toContain('¿Este es su lote?');
    } else {
        expect($html)->toContain('data-test="your-lot"')->toContain($text);
    }
})->with([
    'both, available' => [true, true, 'available', 'Visítelo con un asesor antes de separarlo, o escríbanos por WhatsApp.'],
    'only the visit, available' => [true, false, 'available', 'Visítelo con un asesor antes de separarlo.'],
    'only WhatsApp, available' => [false, true, 'available', 'Escríbanos por WhatsApp para separarlo.'],
    'both, sold' => [true, true, 'sold', 'Pregunte por otras unidades del proyecto: visítelo con un asesor o escríbanos por WhatsApp.'],
    'only the visit, sold' => [true, false, 'sold', 'Pregunte por otras unidades del proyecto: visítelo con un asesor.'],
    'only WhatsApp, sold' => [false, true, 'sold', 'Pregunte por otras unidades del proyecto: escríbanos por WhatsApp.'],
    'neither' => [false, false, 'available', null],
]);

it('keeps only "¿Este es su lote?" in the aside, with the advisors after the plan and the price inclusions, and no aside without any channel', function () {
    $project = planProject();
    ProjectPriceInclusion::query()->forceCreate(['project_id' => $project->id, 'label' => 'Mojones inventados', 'sort_order' => 1]);
    $unit = Unit::factory()->for($project)->create();

    expect(publicUnitPage($unit))->not->toContain('data-test="unit-aside"')->not->toContain('lg:grid-cols-[minmax(0,1fr)_22rem]');

    SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    SiteSetting::forgetCurrent();
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
    $html = publicUnitPage($unit);
    $aside = asideOf($html, 'unit-aside');

    expect($html)->toContain('lg:grid-cols-[minmax(0,1fr)_22rem]')
        ->and($aside)->toContain('data-test="your-lot"')->toContain('data-test="visit-request"')->toContain('x-data="stickyIfFits"')
        ->not->toContain('data-test="advisor-contacts"');
});

it('reads the unit, then "¿Este es su lote?", then the advisors and the way back, in the document order', function () {
    $project = planProject();
    ProjectPriceInclusion::query()->forceCreate(['project_id' => $project->id, 'label' => 'Mojones inventados', 'sort_order' => 1]);
    $project->advisors()->attach(Advisor::factory()->public()->create(['whatsapp' => '+573001112233'])->id, ['sort_order' => 1]);
    $unit = Unit::factory()->for($project)->create(['description' => 'Esquinera inventada']);
    PrivacyPolicy::factory()->published()->create();

    $html = publicUnitPage($unit);

    // No order-* class: what is seen first is also what the keyboard and the screen readers reach first.
    expect($html)->not->toMatch('/class="[^"]*(?<![\w-])order-/')
        ->and(substr_count($html, '</aside>'))->toBe(1);
    $this->get(route('site.unit', ['slug' => $project->slug, 'unit' => $unit->id]))->assertSeeInOrder([
        'data-test="unit-price-block"',
        'Esquinera inventada',
        'data-test="payment-plan"',
        'data-test="unit-price-inclusions"',
        'data-test="your-lot"',
        'data-test="visit-request"',
        '</aside>',
        'data-test="advisor-contacts"',
        'data-test="back-to-project"',
    ], false);
});
