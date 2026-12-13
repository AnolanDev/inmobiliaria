<?php

use App\Enums\AmenityStatus;
use App\Enums\DeedType;
use App\Enums\ProjectServiceType;
use App\Enums\UnitType;
use App\Models\Advisor;
use App\Models\Amenity;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\ProjectMedia;
use App\Models\ProjectPriceInclusion;
use App\Models\ProjectService;
use App\Models\ProjectTravelTime;
use App\Models\Reservation;
use App\Models\SiteSetting;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * The public project page (/proyectos/{slug}): only published projects, the
 * units with their public status, the sale terms with the value per m², the
 * public advisors in the project's order, and nothing asked of a third
 * party (map tiles, video players) before the visitor clicks.
 */

/**
 * The page's aside, from its opening tag to its end.
 */
function asideOf(string $html, string $test): string
{
    $marker = strpos($html, 'data-test="'.$test.'"');
    expect($marker)->not->toBeFalse();
    $start = (int) strrpos(substr($html, 0, (int) $marker), '<aside');

    return substr($html, $start, (int) strpos($html, '</aside>', $start) - $start);
}

function publicProjectPage(Project $project, array $query = []): string
{
    return test()->get(route('site.project', ['slug' => $project->slug, ...$query]))->assertOk()->getContent();
}

/**
 * The HTML without the <template> blocks: what the browser renders before
 * any click.
 */
function withoutTemplates(string $html): string
{
    return (string) preg_replace('#<template\b.*?</template>#s', '', $html);
}

it('shows a published project to guests', function () {
    $project = catalogProject(['name' => 'Altos Inventados', 'description' => "Primera línea\nSegunda línea"]);

    $this->get(route('site.project', $project->slug))
        ->assertOk()
        ->assertSee('Altos Inventados')
        ->assertSee('Primera línea<br>', false)
        ->assertSee($project->municipality->name);
});

it('answers 404 for a draft, an unknown slug or a numeric address', function () {
    $draft = Project::factory()->create(['municipality_id' => catalogMunicipality()->id]);

    $this->get(route('site.project', $draft->slug))->assertNotFound();
    $this->get('/proyectos/no-existe-inventado')->assertNotFound();
    $this->get('/proyectos/123')->assertNotFound();
});

it('links each catalog card to its project page', function () {
    $project = catalogProject();

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSee('href="'.route('site.project', $project->slug).'"', false);
});

it('shows the sale terms with the reference value per m²', function () {
    $project = catalogProject([
        'reservation_amount' => 3_000_000,
        'down_payment_percent' => 30,
        'down_payment_installments' => 6,
        'balance_installments' => 36,
        'reference_price_per_m2' => 187_000,
        'reservation_days' => 13,
    ]);
    catalogUnit($project, 95);
    catalogUnit($project, 110);

    $html = publicProjectPage($project);

    expect($html)
        ->toContain('Condiciones de venta')
        ->toContain('$ 95.000.000')
        ->toContain('2 disponibles')
        ->toContain('$ 3.000.000')
        ->toContain('30 % del precio, en 6 cuotas mensuales')
        ->toContain('En 36 cuotas mensuales, sin intereses')
        ->toContain('Valor del m²')
        ->toContain('$ 187.000');
});

it('reads the project with its public columns only', function () {
    $project = catalogProject(['reservation_days' => 13]);

    $response = $this->get(route('site.project', $project->slug))->assertOk();

    expect(array_keys($response->viewData('project')->getAttributes()))->toEqualCanonicalizing(Project::PUBLIC_COLUMNS);
});

it('leaves out the value per m² when the project has no reference value', function () {
    $project = catalogProject(['reference_price_per_m2' => null]);

    expect(publicProjectPage($project))->not->toContain('Valor del m²');
});

it('lists the units with their public status, and a price only for available and reserved ones', function () {
    $project = catalogProject();
    catalogUnit($project, 95)->forceFill(['code' => 'A-01'])->save();
    Reservation::factory()->for(tap(catalogUnit($project, 85), fn (Unit $unit) => $unit->forceFill(['code' => 'A-02'])->save()))->create();
    Reservation::factory()->for(tap(catalogUnit($project, 75), fn (Unit $unit) => $unit->forceFill(['code' => 'A-03'])->save()))->pastDeadline()->create();
    Unit::factory()->for($project)->sold()->create(['code' => 'A-04', 'area_m2' => '1000.00', 'price_per_m2' => 65_000]);
    Unit::factory()->for($project)->blocked()->create(['code' => 'A-05', 'area_m2' => '1000.00', 'price_per_m2' => 55_000]);

    $html = publicProjectPage($project);

    expect($html)
        ->toContain('$ 95.000.000')
        ->toContain('$ 85.000.000')
        ->toContain('$ 75.000.000')
        ->not->toContain('$ 65.000.000')
        ->not->toContain('$ 55.000.000');

    $this->get(route('site.project', $project->slug))->assertSeeInOrder([
        'A-01', 'Disponible',
        'A-02', 'Separado',
        'A-03', 'Disponible',
        'A-04', 'Vendido',
        'A-05', 'No disponible',
    ]);
});

it('filters the units by status and type in the URL', function (array $query, array $codes) {
    $project = catalogProject();
    Unit::factory()->for($project)->create(['code' => 'L-01']);
    Unit::factory()->for($project)->create(['code' => 'C-01', 'type' => UnitType::House]);
    Reservation::factory()->for(Unit::factory()->for($project)->create(['code' => 'L-02']))->create();
    Unit::factory()->for($project)->sold()->create(['code' => 'L-03']);
    Unit::factory()->for($project)->blocked()->create(['code' => 'L-04']);

    $component = Livewire::withQueryParams($query)
        ->test('site.project-units', ['projectId' => $project->id, 'projectSlug' => $project->slug]);

    expect($component->instance()->units->pluck('code')->all())->toBe($codes);
})->with([
    'available' => [['estado' => 'available'], ['C-01', 'L-01']],
    'reserved' => [['estado' => 'reserved'], ['L-02']],
    'sold' => [['estado' => 'sold'], ['L-03']],
    'not available' => [['estado' => 'unavailable'], ['L-04']],
    'houses' => [['tipo' => 'house'], ['C-01']],
    'unknown values' => [['estado' => 'castle', 'tipo' => 'boat'], ['C-01', 'L-01', 'L-02', 'L-03', 'L-04']],
]);

it('never sends the custom price mark to the site', function () {
    $project = catalogProject();
    Unit::factory()->for($project)->customPrice(123_000)->create(['area_m2' => '1000.00']);

    $component = Livewire::test('site.project-units', ['projectId' => $project->id, 'projectSlug' => $project->slug]);

    expect(array_keys($component->instance()->units->first()->getAttributes()))->not->toContain('price_per_m2_is_custom')
        ->and($component->html())->not->toContain('price_per_m2_is_custom')
        ->and(publicProjectPage($project))->not->toContain('price_per_m2_is_custom');
});

it('stops listing the units once the project is unpublished, even on a page already open', function () {
    $project = catalogProject();
    $lot = catalogUnit($project, 95);
    catalogUnit($project, 96, UnitType::House);
    $component = Livewire::test('site.project-units', ['projectId' => $project->id, 'projectSlug' => $project->slug])
        ->assertSee($lot->code);

    Project::query()->whereKey($project->id)->update(['published_at' => null]);

    $component->set('status', 'available')
        ->assertDontSee($lot->code);
    expect($component->instance()->units->total())->toBe(0)
        ->and($component->instance()->types())->toBe([]);
});

it('shows the amenities in the project order, saying which ones are not built yet', function () {
    $project = catalogProject();
    $pool = Amenity::factory()->create(['name' => 'Piscina Inventada']);
    $lake = Amenity::factory()->inactive()->create(['name' => 'Lago Inventado']);
    $project->amenities()->attach([
        $lake->id => ['status' => AmenityStatus::Planned->value, 'sort_order' => 1],
        $pool->id => ['status' => AmenityStatus::Ready->value, 'sort_order' => 2],
    ]);

    $this->get(route('site.project', $project->slug))
        ->assertOk()
        ->assertSeeInOrder(['Lago Inventado', 'Proyectada (aún no construida)', 'Piscina Inventada', 'Lista']);
});

it('shows only public advisors, in the order chosen for the project, with their WhatsApp chat', function () {
    $project = catalogProject(['name' => 'Valle Inventado']);
    $first = Advisor::factory()->public()->create(['name' => 'Zoila Inventada', 'sort_order' => 9, 'whatsapp' => '+573001112233']);
    $second = Advisor::factory()->public()->create(['name' => 'Ana Inventada', 'sort_order' => 1]);
    $private = Advisor::factory()->create(['name' => 'Privado Inventado']);
    $project->advisors()->attach([
        $second->id => ['sort_order' => 2],
        $first->id => ['sort_order' => 1],
        $private->id => ['sort_order' => 3],
    ]);

    $this->get(route('site.project', $project->slug))
        ->assertOk()
        ->assertSeeInOrder(['Zoila Inventada', 'Ana Inventada'])
        ->assertDontSee('Privado Inventado')
        ->assertSee('Quiero que me contacten')
        ->assertSee('https://wa.me/573001112233?text='.rawurlencode('Hola, me interesa el proyecto Valle Inventado.'), false);
});

it('offers "Llamar" and "Correo" on the project and unit pages, never the number or the address as text', function (string $page) {
    $project = catalogProject();
    $unit = catalogUnit($project, 100);
    $project->advisors()->attach(Advisor::factory()->public()->create([
        'name' => 'Zoila Inventada', 'phone' => '+576045553333', 'email' => 'zoila.inventada@example.com',
    ])->id, ['sort_order' => 1]);

    $html = (string) $this->get($page === 'project' ? route('site.project', $project->slug) : route('site.unit', [$project->slug, $unit->id]))
        ->assertOk()->getContent();
    $contacts = (string) str($html)->after('data-test="advisor-contacts"')->before('</section>');

    expect($contacts)->toContain('href="tel:+576045553333"')->toContain('aria-label="Llamar a Zoila Inventada"')
        ->toContain('href="mailto:zoila.inventada@example.com"')->toContain('aria-label="Enviar un correo a Zoila Inventada"')
        ->and(strip_tags($html))->not->toContain('604 555 3333')->not->toContain('zoila.inventada@example.com');
})->with(['project', 'unit']);

it('asks nothing of the map server or the video players before a click', function (array $video) {
    $project = catalogProject(['latitude' => 6.2442, 'longitude' => -75.5812, ...$video]);

    $html = withoutTemplates(publicProjectPage($project));

    expect($html)
        ->toContain('Ver mapa')
        ->not->toContain('<iframe')
        ->not->toContain('src="https://www.youtube')
        ->not->toContain('src="https://player.vimeo')
        ->not->toContain('src="https://tile.')
        ->not->toContain('leaflet');
})->with([
    'YouTube' => [['video_source' => 'link', 'video_provider' => 'youtube', 'video_external_id' => 'AbCdEfGhIj0']],
    'Vimeo' => [['video_source' => 'link', 'video_provider' => 'vimeo', 'video_external_id' => '123456789']],
]);

it('loads an uploaded video only when it plays', function () {
    $project = catalogProject(['video_source' => 'upload', 'video_path' => 'projects/videos/inventado.mp4']);

    expect(publicProjectPage($project))->toContain('preload="none"');
});

it('sends a Referrer-Policy header', function () {
    $project = catalogProject();

    $this->get(route('site.project', $project->slug))->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $this->get(route('home'))->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('shows no image of the description, only its alternative text', function () {
    $project = catalogProject(['description' => "Vista del lote: ![Lago <inventado> & bosque](https://imagenes.example.com/lago.jpg \"Título\")\n\n[![Portada inventada](https://imagenes.example.com/b.png)](https://example.com/folleto)"]);

    expect(publicProjectPage($project))
        ->toContain('Vista del lote: Lago &lt;inventado&gt; &amp; bosque')
        ->toContain('<a href="https://example.com/folleto">Portada inventada</a>')
        ->not->toContain('imagenes.example.com')
        ->not->toContain('<img src="https://imagenes');
});

it('escapes the texts it shows', function () {
    $project = catalogProject(['name' => '<script>alert(1)</script>', 'description' => '<b>negrita</b> [enlace](javascript:alert(1))']);
    Unit::factory()->for($project)->create(['code' => '<i>U-1</i>']);
    $advisor = Advisor::factory()->public()->create(['name' => '<u>Asesor</u>']);
    $project->advisors()->attach($advisor->id, ['sort_order' => 1]);

    $html = publicProjectPage($project);

    expect($html)
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<b>negrita</b>')
        ->not->toContain('javascript:alert')
        ->not->toContain('<i>U-1</i>')
        ->not->toContain('<u>Asesor</u>')
        ->toContain('&lt;i&gt;U-1&lt;/i&gt;');
});

it('runs the same number of queries for a small project as for a large one', function () {
    $queriesFor = function (int $size): int {
        $project = catalogProject();
        ProjectMedia::factory()->count($size)->for($project)->create();

        foreach (range(1, $size) as $number) {
            Reservation::factory()->for(catalogUnit($project, 90 + $number))->create();
            catalogUnit($project, 50 + $number);
            $project->amenities()->attach(Amenity::factory()->create()->id, ['status' => AmenityStatus::Ready->value, 'sort_order' => $number]);
            $project->advisors()->attach(Advisor::factory()->public()->create()->id, ['sort_order' => $number]);
        }

        // As many as each list allows: one query per list, whatever their length.
        foreach (array_slice(ProjectServiceType::cases(), 0, min($size, 6)) as $service) {
            ProjectService::query()->forceCreate(['project_id' => $project->id, 'service' => $service->value]);
        }

        foreach (range(1, min($size, 8)) as $position) {
            ProjectTravelTime::query()->forceCreate(['project_id' => $project->id, 'place' => "Lugar {$position} Inventado", 'minutes' => 10 * $position, 'sort_order' => $position]);
            ProjectPriceInclusion::query()->forceCreate(['project_id' => $project->id, 'label' => "Línea {$position} inventada", 'sort_order' => $position]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('site.project', $project->slug))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($queriesFor(2))->toBe($queriesFor(10));
});

/*
 * The listing details on the project page: summary, lot sizes, services,
 * legal details, travel times, masterplan and the brochure download. Each
 * block only appears with data.
 */

/**
 * @param  array<string, mixed>  $attributes
 */
function projectWithListingDetails(array $attributes = []): Project
{
    $project = catalogProject([
        'summary' => 'Resumen inventado del proyecto',
        'deed_type' => DeedType::Individual,
        'subdivision_license_number' => 'LIC-0003-INVENTADA',
        'subdivision_license_date' => '2025-02-20',
        'masterplan_path' => 'projects/1/masterplan/plano-web.webp',
        'masterplan_thumb_path' => 'projects/1/masterplan/plano-thumb.webp',
        'masterplan_width' => 2560,
        'masterplan_height' => 1440,
        ...$attributes,
    ]);
    ProjectService::query()->forceCreate(['project_id' => $project->id, 'service' => 'water', 'detail' => 'Acueducto inventado']);
    ProjectTravelTime::query()->forceCreate(['project_id' => $project->id, 'place' => 'Pueblo Inventado', 'minutes' => 45, 'sort_order' => 1]);
    ProjectPriceInclusion::query()->forceCreate(['project_id' => $project->id, 'label' => 'Gastos de escritura', 'sort_order' => 1]);

    return $project;
}

/**
 * A published project whose brochure is on the (fake) private disk.
 *
 * @param  array<string, mixed>  $attributes
 */
function projectWithBrochure(array $attributes = []): Project
{
    Storage::disk('local')->put('brochures/9/aleatorio.pdf', "%PDF-1.4\n%%EOF\n");

    return catalogProject(['slug' => 'altos-inventados', 'brochure_path' => 'brochures/9/aleatorio.pdf', 'brochure_kilobytes' => 1, ...$attributes]);
}

it('shows each block with its data', function () {
    $html = publicProjectPage(projectWithListingDetails());

    expect($html)
        ->toContain('Resumen inventado del proyecto')
        ->toContain(__('Services'))->toContain(__('Water'))->toContain('Acueducto inventado')
        ->toContain(__('Legal certainty'))->toContain(__('Individual deed'))->toContain('LIC-0003-INVENTADA')->toContain('20/02/2025')
        ->toContain(__('The price includes'))->toContain('Gastos de escritura')
        ->toContain(__('Travel times'))->toContain('Pueblo Inventado')->toContain('45 min')
        ->toContain('data-test="masterplan"');
});

it('calls the masterplan "Plano general" in every visible text', function () {
    $project = projectWithListingDetails(['name' => 'Lomas Inventadas']);
    $response = $this->get(route('site.project', $project->slug));

    $response->assertSeeText('Plano general')->assertSeeText('Ampliar plano general')
        ->assertSee('alt="Plano general de Lomas Inventadas"', false)
        ->assertDontSeeText('Masterplan')->assertDontSee('alt="Masterplan', false);
});

it('leaves out every block without data', function () {
    $html = publicProjectPage(catalogProject());

    expect($html)
        ->not->toContain('data-test="summary"')
        ->not->toContain('data-test="services"')
        ->not->toContain('data-test="legal-details"')
        ->not->toContain('data-test="travel-times"')
        ->not->toContain('data-test="masterplan"')
        ->not->toContain('data-test="fact-lot-sizes"')
        ->not->toContain('data-test="brochure-download"');
});

it('shows the price inclusions alone when there is no deed or license', function () {
    $project = catalogProject();
    ProjectPriceInclusion::query()->forceCreate(['project_id' => $project->id, 'label' => 'Mojones inventados', 'sort_order' => 1]);

    expect(publicProjectPage($project))->toContain('data-test="legal-details"')->toContain('Mojones inventados');
});

it('requests the large masterplan only after a click', function () {
    $html = publicProjectPage(projectWithListingDetails());

    expect(withoutTemplates($html))->toContain('plano-thumb.webp')->not->toContain('plano-web.webp')
        ->and($html)->toContain('plano-web.webp');
});

it('gives the lot sizes of the units for sale only', function () {
    $project = catalogProject();
    Unit::factory()->for($project)->create(['area_m2' => '250.00', 'price_per_m2' => 100_000]);
    Unit::factory()->for($project)->create(['area_m2' => '1200.50', 'price_per_m2' => 100_000]);
    Unit::factory()->for($project)->sold()->create(['area_m2' => '90.00', 'price_per_m2' => 100_000]);
    Unit::factory()->for($project)->blocked()->create(['area_m2' => '5000.00', 'price_per_m2' => 100_000]);
    Reservation::factory()->for(Unit::factory()->for($project)->create(['area_m2' => '100.00', 'price_per_m2' => 100_000]))->create();

    expect(publicProjectPage($project))->toContain(__('Lots from :from to :to', ['from' => '250', 'to' => '1.200,5 m²']));
});

it('says "From … to" when not every unit for sale is a lot, and one size when all are equal', function () {
    $mixed = catalogProject();
    Unit::factory()->for($mixed)->create(['area_m2' => '300.00', 'price_per_m2' => 100_000]);
    Unit::factory()->for($mixed)->create(['type' => UnitType::House, 'area_m2' => '600.00', 'price_per_m2' => 100_000]);
    $equal = catalogProject();
    Unit::factory()->count(2)->for($equal)->create(['area_m2' => '500.00', 'price_per_m2' => 100_000]);

    expect(publicProjectPage($mixed))->toContain(__('From :from to :to', ['from' => '300', 'to' => '600 m²']))
        ->and(publicProjectPage($equal))->toContain(__('Lots of :area', ['area' => '500 m²']));
});

describe('brochure', function () {
    beforeEach(function () {
        Storage::fake('local');
    });

    it('is downloaded as an attachment named after the project, never shown in the browser', function () {
        projectWithBrochure();

        $response = $this->get(route('site.brochure', 'altos-inventados'))->assertOk();

        expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=brochure-altos-inventados.pdf')
            ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->streamedContent())->toStartWith('%PDF-');
    });

    it('is offered with a download button, without revealing where the file is', function () {
        $html = publicProjectPage(projectWithBrochure());

        expect($html)->toContain(__('Download brochure'))
            ->toContain(route('site.brochure', 'altos-inventados'))
            ->not->toContain('aleatorio');
    });

    it('answers 404 for a draft, a project without brochure or a missing file', function () {
        projectWithBrochure(['published_at' => null]);
        catalogProject(['slug' => 'sin-folleto']);
        catalogProject(['slug' => 'archivo-perdido', 'brochure_path' => 'brochures/9/no-existe.pdf', 'brochure_kilobytes' => 1]);

        $this->get(route('site.brochure', 'altos-inventados'))->assertNotFound();
        $this->get(route('site.brochure', 'sin-folleto'))->assertNotFound();
        $this->get(route('site.brochure', 'archivo-perdido'))->assertNotFound();
    });
});

it('never sends the brochure path to the site', function () {
    expect(Project::PUBLIC_COLUMNS)->not->toContain('brochure_path');
});

/*
 * The project page after design v2 (E5c-3): the facts strip, the order of
 * the blocks, the summary with the folded description, the deed wording,
 * the gallery and the units as cards with their filters.
 */

/**
 * The facts strip as label => value, in its order.
 *
 * @return array<string, string>
 */
function factsStrip(string $html): array
{
    if (preg_match('#data-test="project-facts">(.*?)</dl>#s', $html, $strip) !== 1) {
        return [];
    }

    preg_match_all('#<dt[^>]*>(.*?)</dt>\s*<dd[^>]*>(.*?)</dd>#s', $strip[1], $facts, PREG_SET_ORDER);

    return collect($facts)->mapWithKeys(fn (array $fact): array => [
        html_entity_decode(trim($fact[1]), ENT_QUOTES) => html_entity_decode(trim($fact[2]), ENT_QUOTES),
    ])->all();
}

describe('facts strip', function () {
    it('shows each fact with its data: sizes, lowest price, units available, first travel time and deed', function () {
        $project = catalogProject(['deed_type' => DeedType::Individual]);
        Unit::factory()->for($project)->create(['area_m2' => '300.00', 'price_per_m2' => 100_000]);
        Unit::factory()->for($project)->create(['area_m2' => '600.00', 'price_per_m2' => 100_000]);
        Unit::factory()->for($project)->sold()->create(['area_m2' => '100.00', 'price_per_m2' => 100_000]);
        ProjectTravelTime::query()->forceCreate(['project_id' => $project->id, 'place' => 'Aeropuerto Inventado', 'minutes' => 90, 'sort_order' => 2]);
        ProjectTravelTime::query()->forceCreate(['project_id' => $project->id, 'place' => 'Pueblo Inventado', 'minutes' => 45, 'sort_order' => 1]);

        $facts = factsStrip(publicProjectPage($project));

        expect($facts)->toBe([
            'Tamaño de los lotes' => 'Lotes de 300 a 600 m²',
            'Desde' => '$ 30.000.000',
            'Disponibles' => '2 unidades',
            'Pueblo Inventado' => '45 min',
            'Escritura' => 'Individual',
        ]);
    });

    it('leaves out the facts without data, and says when no unit is available', function () {
        $project = catalogProject();
        Unit::factory()->for($project)->sold()->create();

        expect(factsStrip(publicProjectPage($project)))->toBe(['Disponibles' => 'Sin unidades disponibles']);
    });

    it('keeps "Agendar visita" with no unit available, while a policy is published', function () {
        PrivacyPolicy::factory()->published()->create();
        $project = catalogProject();

        expect(publicProjectPage($project))
            ->toContain('data-test="header-visit"')
            ->toContain('data-test="project-visit"')
            ->toContain('data-test="mobile-bar-visit"')
            ->toContain('data-test="visit-request"');
    });
});

it('words each deed type, never sounding like a deed already handed over while in process', function (array $attributes, string $fact, string $block, ?string $absent) {
    $project = catalogProject($attributes);

    $response = $this->get(route('site.project', $project->slug))->assertOk()->assertSeeText($block);

    expect(factsStrip((string) $response->getContent())['Escritura'])->toBe($fact);
    if ($absent !== null) {
        $response->assertDontSeeText($absent);
    }
})->with([
    'individual' => [['deed_type' => DeedType::Individual], 'Individual', 'Escritura individual', null],
    'in process' => [['deed_type' => DeedType::InProcess], 'En trámite', 'Escritura en trámite: la escritura individual de cada lote se está tramitando. Su asesor le informa en qué etapa va.', 'Escritura individual'],
    'other' => [['deed_type' => DeedType::Other, 'deed_type_other' => 'Escritura colectiva inventada'], 'Escritura colectiva inventada', 'Escritura colectiva inventada', null],
]);

it('puts the amenities right after the facts strip, and then the summary, video, services, site plan, units, sale terms, advisors, legal details and how to get there', function () {
    SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    $project = projectWithListingDetails(['description' => 'Descripción inventada', 'video_source' => 'link', 'video_provider' => 'youtube', 'video_external_id' => 'AbCdEfGhIj0']);
    $project->amenities()->attach(Amenity::factory()->create()->id, ['status' => AmenityStatus::Ready->value, 'sort_order' => 1]);
    catalogUnit($project, 100);

    $this->get(route('site.project', $project->slug))->assertOk()->assertSeeInOrder([
        'data-test="project-facts"',
        'data-test="amenities"',
        'data-test="summary"',
        'data-test="video"',
        'data-test="services"',
        'data-test="masterplan"',
        'data-test="project-units"',
        'data-test="sale-terms"',
        'data-test="advisor-contacts"',
        'data-test="legal-details"',
        'data-test="how-to-get-there"',
    ], false);
});

it('keeps only the visit form in the aside, and gives the main column the whole width without it', function () {
    SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    $project = catalogProject();

    $withoutPolicy = publicProjectPage($project);

    expect($withoutPolicy)->not->toContain('data-test="project-aside"')
        ->not->toContain('lg:grid-cols-[minmax(0,1fr)_22rem]')
        ->toContain('data-test="sale-terms"')
        ->toContain('data-test="advisor-contacts"');

    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
    $html = publicProjectPage($project);
    $aside = asideOf($html, 'project-aside');

    expect($html)->toContain('lg:grid-cols-[minmax(0,1fr)_22rem]')
        ->and($aside)->toContain('data-test="visit-request"')->toContain('x-data="stickyIfFits"')
        ->not->toContain('data-test="sale-terms"')
        ->not->toContain('data-test="advisor-contacts"');
});

it('folds the full description under the summary, and shows it open without one', function (array $attributes, bool $summary, bool $folded, bool $description) {
    $html = publicProjectPage(catalogProject($attributes));

    expect(str_contains($html, 'data-test="summary"'))->toBe($summary)
        ->and(str_contains($html, 'data-test="description-details"'))->toBe($folded)
        ->and(str_contains($html, 'data-test="description"'))->toBe($description)
        ->and(str_contains($html, __('Read the full description')))->toBe($folded);
})->with([
    'summary and description' => [['summary' => 'Resumen inventado', 'description' => 'Descripción inventada'], true, true, true],
    'only the summary' => [['summary' => 'Resumen inventado', 'description' => null], true, false, false],
    'only the description' => [['summary' => null, 'description' => 'Descripción inventada'], false, false, true],
]);

it('shows the cover and 2 more photos, and the rest only in the viewer, after a click', function () {
    $project = catalogProject();
    $photos = collect(range(1, 4))->map(fn (int $position) => ProjectMedia::factory()->for($project)->create(['sort_order' => $position]));

    $html = publicProjectPage($project);
    $beforeClick = withoutTemplates($html);

    expect($beforeClick)
        ->toContain($photos[0]->thumbUrl())->toContain($photos[1]->thumbUrl())
        ->not->toContain($photos[2]->thumbUrl())->not->toContain($photos[2]->webUrl())
        ->not->toContain($photos[3]->thumbUrl())->not->toContain($photos[3]->webUrl())
        ->toContain(__('See the :count photos', ['count' => 5]))
        ->and($html)->toContain($photos[3]->webUrl());
});

it('has no "Agendar visita" while no policy is published, and the phone bar keeps WhatsApp', function () {
    SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    // A draft is not a policy in force.
    PrivacyPolicy::factory()->create();
    $project = catalogProject();

    $response = $this->get(route('site.project', $project->slug))->assertOk();

    $response->assertDontSeeText(__('Schedule a visit'))
        ->assertDontSee('data-test="project-visit"', false)
        ->assertDontSee('data-test="mobile-bar-visit"', false)
        ->assertSee('data-test="whatsapp-bar"', false);
});

describe('units as cards', function () {
    beforeEach(function () {
        $this->project = catalogProject();
        Unit::factory()->for($this->project)->create(['code' => 'A-01', 'area_m2' => '900.00']);
        Unit::factory()->for($this->project)->create(['code' => 'A-02', 'area_m2' => '300.00']);
        Unit::factory()->for($this->project)->sold()->create(['code' => 'A-03', 'area_m2' => '100.00']);
        Unit::factory()->for($this->project)->create(['code' => 'A-04', 'area_m2' => '300.00']);
    });

    it('shows all units or only the available ones, by code or from the smallest area', function (array $query, array $codes) {
        $component = Livewire::withQueryParams($query)
            ->test('site.project-units', ['projectId' => $this->project->id, 'projectSlug' => $this->project->slug]);

        expect($component->instance()->units->pluck('code')->all())->toBe($codes);
    })->with([
        'all, by code' => [[], ['A-01', 'A-02', 'A-03', 'A-04']],
        'available' => [['estado' => 'available'], ['A-01', 'A-02', 'A-04']],
        'by size' => [['orden' => 'tamano'], ['A-03', 'A-02', 'A-04', 'A-01']],
        'available by size' => [['estado' => 'available', 'orden' => 'tamano'], ['A-02', 'A-04', 'A-01']],
        'unknown order' => [['orden' => 'precio'], ['A-01', 'A-02', 'A-03', 'A-04']],
    ]);

    it('switches between all and available, and the order by size on and off, with the pressed state', function () {
        $component = Livewire::test('site.project-units', ['projectId' => $this->project->id, 'projectSlug' => $this->project->slug]);

        $pressed = function () use ($component): array {
            preg_match_all('/aria-pressed="true"[^>]*data-test="(units-[a-z-]+)"/', $component->html(), $matches);

            return $matches[1];
        };

        expect($pressed())->toBe(['units-all']);

        $component->call('showAvailable')->call('toggleSortBySize');

        $component->assertSet('status', 'available')->assertSet('sort', 'tamano');
        expect($pressed())->toBe(['units-available', 'units-by-size'])
            ->and($component->instance()->units->pluck('code')->all())->toBe(['A-02', 'A-04', 'A-01']);

        $component->call('toggleSortBySize')->call('showAll');

        $component->assertSet('status', '')->assertSet('sort', '');
        expect($pressed())->toBe(['units-all'])
            ->and($component->instance()->units->pluck('code')->all())->toBe(['A-01', 'A-02', 'A-03', 'A-04']);
    });

    it('offers the type only when the project has more than one', function () {
        $component = fn () => Livewire::test('site.project-units', ['projectId' => $this->project->id, 'projectSlug' => $this->project->slug]);

        $component()->assertDontSeeHtml('id="units-type"');

        Unit::factory()->for($this->project)->create(['code' => 'C-01', 'type' => UnitType::House]);

        $component()->assertSeeHtml('id="units-type"');
    });
});

it('shows no units block for a project without units', function () {
    $project = catalogProject();

    $component = Livewire::test('site.project-units', ['projectId' => $project->id, 'projectSlug' => $project->slug]);

    $component->assertDontSeeHtml('data-test="project-units"')->assertDontSeeText(__('Units'));
});

it('shows the advisors block only with public advisors or the general WhatsApp', function () {
    $project = catalogProject();

    expect(publicProjectPage($project))->not->toContain('data-test="advisor-contacts"')->not->toContain('Quiero que me contacten');

    SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    SiteSetting::forgetCurrent();

    expect(publicProjectPage($project))->toContain('data-test="advisor-contacts"')->toContain('data-test="general-whatsapp"');
});
