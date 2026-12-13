<?php

use App\Enums\AmenityStatus;
use App\Enums\UnitType;
use App\Enums\Zone;
use App\Models\Amenity;
use App\Models\Country;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * The public catalog (/proyectos) and the project cards it shares with the
 * home page: only published projects, filters in the URL, and "available"
 * meaning for sale now (no current reservation).
 * Projects use the DIVIPOLA municipalities already loaded (catalogProject()
 * in tests/Pest.php), so Colombia stays the only country unless a test
 * creates another one.
 */

/**
 * @return list<string>
 */
function catalogNames(array $query = [], int $perPage = 12): array
{
    return Livewire::withQueryParams($query)
        ->test('site.project-catalog', ['perPage' => $perPage])
        ->instance()
        ->projects
        ->pluck('name')
        ->all();
}

it('shows published projects to guests on the home page and on /proyectos', function () {
    catalogProject(['name' => 'Altos Inventados']);
    Project::factory()->create(['name' => 'Borrador Inventado', 'municipality_id' => catalogMunicipality()->id]);

    foreach ([route('home'), route('projects.catalog')] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee('Altos Inventados')
            ->assertDontSee('Borrador Inventado');
    }
});

it('shows every published project on /proyectos without parameters, with each filter on its empty option', function () {
    foreach (['Uno', 'Dos', 'Tres'] as $name) {
        catalogProject(['name' => "Proyecto {$name} Inventado", 'zone' => Zone::Urban]);
    }
    catalogProject(['name' => 'Proyecto Extranjero Inventado', 'zone' => Zone::Rural, 'municipality_id' => Municipality::factory()->create()->id]);
    Project::factory()->create(['name' => 'Borrador Inventado', 'municipality_id' => catalogMunicipality()->id]);

    $html = $this->get(route('projects.catalog'))->assertOk()->getContent();

    $document = new DOMDocument;
    @$document->loadHTML($html);
    $xpath = new DOMXPath($document);
    $selects = $xpath->query('//form[@id="catalog-filters"]//select');
    $selected = [];

    foreach ($selects as $select) {
        $options = $xpath->query('.//option[@selected]', $select);
        $selected[$select->getAttribute('id')] = $options->length === 1 ? $options->item(0)->getAttribute('value') : null;
    }

    expect(substr_count($html, 'data-test="project-card"'))->toBe(4)
        ->and($html)->not->toContain('Borrador Inventado')
        ->and($selected)->toBe([
            'filter-country' => '',
            'filter-zone' => '',
            'filter-department' => '',
            'filter-municipality' => '',
            'filter-type' => '',
            'filter-size' => '',
            'filter-budget' => '',
            'filter-amenity' => '',
        ]);
});

it('says there are no published projects yet when nothing is filtered', function () {
    Project::query()->published()->update(['published_at' => null]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Aún no hay proyectos publicados.')
        ->assertDontSee('Ningún proyecto coincide con su búsqueda.');

    $this->get(route('projects.catalog', ['zona' => 'rural']))
        ->assertOk()
        ->assertSee('Ningún proyecto coincide con su búsqueda.');
});

it('calls the rural zone "Campestre"', function () {
    catalogProject(['zone' => Zone::Rural]);

    expect(Zone::Rural->label())->toBe('Campestre');

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSee('Campestre')
        ->assertDontSee('>Rural<', false);
});

it('shows the first 6 projects of the manual order on the home page and pages the catalog by 12 in that order', function () {
    // The manual order runs against the publication dates: the order wins.
    foreach (range(1, 13) as $number) {
        catalogProject(['name' => sprintf('Proyecto Inventado %02d', $number), 'sort_order' => 14 - $number, 'published_at' => now()->subDays($number)]);
    }

    $home = $this->get(route('home'))->assertOk()->assertSee('data-test="all-projects"', false)->getContent();
    $catalog = $this->get(route('projects.catalog'))->assertOk()->getContent();

    expect(substr_count($home, 'data-test="project-card"'))->toBe(6)
        ->and($home)->toContain('Proyecto Inventado 13')->toContain('Proyecto Inventado 08')->not->toContain('Proyecto Inventado 07')
        ->and(substr_count($catalog, 'data-test="project-card"'))->toBe(12)
        ->and(array_slice(catalogNames(), 0, 3))->toBe(['Proyecto Inventado 13', 'Proyecto Inventado 12', 'Proyecto Inventado 11']);

    $this->get(route('projects.catalog', ['pagina' => 2]))
        ->assertOk()
        ->assertSee('Proyecto Inventado 01')
        ->assertDontSee('Proyecto Inventado 13');
});

it('keeps the manual order with filters, the id breaking ties', function () {
    // "Segundo" and "Empate" share their place: the older one goes first.
    catalogProject(['name' => 'Segundo Inventado', 'zone' => Zone::Rural, 'sort_order' => 2]);
    catalogProject(['name' => 'Primero Inventado', 'zone' => Zone::Rural, 'sort_order' => 1]);
    catalogProject(['name' => 'Urbano Inventado', 'zone' => Zone::Urban, 'sort_order' => 0]);
    catalogProject(['name' => 'Empate Inventado', 'zone' => Zone::Rural, 'sort_order' => 2]);

    expect(catalogNames(['zona' => 'rural']))->toBe(['Primero Inventado', 'Segundo Inventado', 'Empate Inventado']);
});

it('shows a draft, once published, in the place it already had', function () {
    catalogProject(['name' => 'Primero Inventado', 'sort_order' => 1]);
    $draft = catalogProject(['name' => 'Medio Inventado', 'sort_order' => 2, 'published_at' => null]);
    catalogProject(['name' => 'Último Inventado', 'sort_order' => 3]);

    expect(catalogNames())->toBe(['Primero Inventado', 'Último Inventado']);

    $draft->forceFill(['published_at' => now()])->save();

    expect(catalogNames())->toBe(['Primero Inventado', 'Medio Inventado', 'Último Inventado']);
});

it('counts only the units for sale now, and "From" is the lowest of them', function () {
    $project = catalogProject(['name' => 'Valle Inventado']);
    catalogUnit($project, 110);
    Reservation::factory()->for(catalogUnit($project, 95))->pastDeadline()->create();
    Reservation::factory()->for(catalogUnit($project, 85))->create();
    Unit::factory()->for($project)->sold()->create(['area_m2' => '1000.00', 'price_per_m2' => 55_000]);
    Unit::factory()->for($project)->blocked()->create(['area_m2' => '1000.00', 'price_per_m2' => 45_000]);

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSee('2 disponibles')
        ->assertSee('Desde')
        ->assertSee('$ 95.000.000')
        ->assertDontSee('$ 85.000.000')
        ->assertDontSee('$ 55.000.000')
        ->assertDontSee('$ 45.000.000');
});

it('says so when a project has no units for sale, without a "From" price', function () {
    $project = catalogProject(['name' => 'Cerro Inventado']);
    Reservation::factory()->for(catalogUnit($project, 85))->create();
    Unit::factory()->for($project)->sold()->create(['area_m2' => '1000.00', 'price_per_m2' => 55_000]);

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSee('Sin unidades disponibles')
        ->assertDontSee('Desde')
        ->assertDontSee('$ 85.000.000');
});

it('filters by zone', function () {
    catalogProject(['name' => 'Campo Inventado', 'zone' => Zone::Rural]);
    catalogProject(['name' => 'Ciudad Inventada', 'zone' => Zone::Urban]);

    expect(catalogNames(['zona' => 'rural']))->toBe(['Campo Inventado']);
});

it('filters by department and municipality, and offers only places with published projects', function () {
    $first = catalogMunicipality();
    $other = Municipality::query()->where('department_id', '!=', $first->department_id)->orderBy('id')->firstOrFail();
    $sibling = Municipality::query()->where('department_id', $first->department_id)->whereKeyNot($first->id)->orderBy('id')->firstOrFail();
    catalogProject(['name' => 'Primero Inventado', 'municipality_id' => $first->id]);
    catalogProject(['name' => 'Vecino Inventado', 'municipality_id' => $sibling->id]);
    catalogProject(['name' => 'Lejano Inventado', 'municipality_id' => $other->id]);
    Project::factory()->create(['municipality_id' => Municipality::query()->orderByDesc('id')->firstOrFail()->id]);

    expect(catalogNames(['departamento' => $first->department_id]))->toEqualCanonicalizing(['Primero Inventado', 'Vecino Inventado'])
        ->and(catalogNames(['departamento' => $first->department_id, 'municipio' => $first->id]))->toBe(['Primero Inventado']);

    $component = Livewire::withQueryParams(['departamento' => $first->department_id])->test('site.project-catalog');

    expect($component->instance()->departments->pluck('id')->all())->toEqualCanonicalizing([$first->department_id, $other->department_id])
        ->and($component->instance()->municipalities->pluck('id')->all())->toEqualCanonicalizing([$first->id, $sibling->id]);
});

it('clears the municipality when the department changes, and offers none without a department', function () {
    $municipality = catalogMunicipality();
    catalogProject(['municipality_id' => $municipality->id]);

    Livewire::withQueryParams(['departamento' => $municipality->department_id, 'municipio' => $municipality->id])
        ->test('site.project-catalog')
        ->set('department', '')
        ->assertSet('municipality', '')
        ->tap(fn ($component) => expect($component->instance()->municipalities)->toBeEmpty());
});

it('filters by unit type and budget looking only at units for sale', function () {
    $houses = catalogProject(['name' => 'Casas Inventadas']);
    catalogUnit($houses, 150, UnitType::House);
    $soldHouse = catalogProject(['name' => 'Casa Vendida Inventada']);
    Unit::factory()->for($soldHouse)->sold()->create(['type' => UnitType::House, 'area_m2' => '1000.00', 'price_per_m2' => 60_000]);
    catalogUnit($soldHouse, 400);
    $reserved = catalogProject(['name' => 'Separado Inventado']);
    Reservation::factory()->for(catalogUnit($reserved, 60, UnitType::House))->create();
    catalogUnit($reserved, 400);
    $blocked = catalogProject(['name' => 'Bloqueado Inventado']);
    Unit::factory()->for($blocked)->blocked()->create(['type' => UnitType::House, 'area_m2' => '1000.00', 'price_per_m2' => 70_000]);
    $expired = catalogProject(['name' => 'Vencido Inventado']);
    Reservation::factory()->for(catalogUnit($expired, 75))->pastDeadline()->create();

    expect(catalogNames(['tipo' => 'house']))->toBe(['Casas Inventadas'])
        ->and(catalogNames(['presupuesto' => '-100000000']))->toBe(['Vencido Inventado'])
        ->and(catalogNames(['tipo' => 'house', 'presupuesto' => '-100000000']))->toBe([])
        ->and(catalogNames(['presupuesto' => '250000000-']))->toEqualCanonicalizing(['Casa Vendida Inventada', 'Separado Inventado']);
});

it('takes each "up to" budget as cumulative, and only "more than" as a floor', function () {
    catalogUnit(catalogProject(['name' => 'Cincuenta Inventado']), 50);
    catalogUnit(catalogProject(['name' => 'Trescientos Inventado']), 300);
    catalogUnit(catalogProject(['name' => 'Tope Inventado']), 250);

    expect(catalogNames(['presupuesto' => '-60000000']))->toBe(['Cincuenta Inventado'])
        ->and(catalogNames(['presupuesto' => '-100000000']))->toBe(['Cincuenta Inventado'])
        ->and(catalogNames(['presupuesto' => '-250000000']))->toEqualCanonicalizing(['Cincuenta Inventado', 'Tope Inventado'])
        ->and(catalogNames(['presupuesto' => '250000000-']))->toBe(['Trescientos Inventado']);

    $this->get(route('projects.catalog', ['presupuesto' => '-100000000']))
        ->assertOk()
        ->assertSee('Cincuenta Inventado')
        ->assertDontSee('Trescientos Inventado');

    Livewire::withQueryParams(['presupuesto' => '-100000000'])->test('site.project-catalog')->assertSet('budget', '-100000000');
});

it('offers the budgets from the configuration', function () {
    config(['catalog.budgets' => [['from' => null, 'to' => 70_000_000], ['from' => 70_000_000, 'to' => null]]]);

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSee(__('Up to :amount', ['amount' => '$ 70.000.000']))
        ->assertSee(__('More than :amount', ['amount' => '$ 70.000.000']))
        ->assertDontSee(__('Up to :amount', ['amount' => '$ 60.000.000']));
});

it('shows the count and the lowest price of the chosen unit type', function () {
    $project = catalogProject();
    catalogUnit($project, 65);
    catalogUnit($project, 160, UnitType::House);

    $this->get(route('projects.catalog', ['tipo' => 'house']))
        ->assertOk()
        ->assertSee('1 disponible')
        ->assertSee('$ 160.000.000')
        ->assertDontSee('$ 65.000.000');
});

it('filters by amenity only when it is ready or under construction', function (AmenityStatus $status, bool $found) {
    $amenity = Amenity::factory()->create();
    $project = catalogProject(['name' => 'Piscina Inventada']);
    $project->amenities()->attach($amenity->id, ['status' => $status->value, 'sort_order' => 1]);
    catalogProject(['name' => 'Sin Amenidad Inventada']);

    expect(catalogNames(['amenidad' => $amenity->id]))->toBe($found ? ['Piscina Inventada'] : []);
})->with([
    'ready' => [AmenityStatus::Ready, true],
    'under construction' => [AmenityStatus::UnderConstruction, true],
    'planned' => [AmenityStatus::Planned, false],
]);

it('hides the country filter while there is only one country', function () {
    catalogProject();

    expect(Country::query()->count())->toBe(1);

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertDontSee('id="filter-country"', false)
        ->assertSee('id="filter-department"', false);
});

it('filters by country when there is more than one', function () {
    catalogProject(['name' => 'Colombiano Inventado']);
    $abroad = Municipality::factory()->create();
    catalogProject(['name' => 'Extranjero Inventado', 'municipality_id' => $abroad->id]);
    $countryId = Department::query()->findOrFail($abroad->department_id)->country_id;

    $this->get(route('projects.catalog'))->assertOk()->assertSee('id="filter-country"', false);

    expect(catalogNames(['pais' => $countryId]))->toBe(['Extranjero Inventado']);
});

it('keeps the filters in the URL with Spanish keys', function () {
    catalogProject(['name' => 'Campo Inventado', 'zone' => Zone::Rural]);
    catalogProject(['name' => 'Ciudad Inventada', 'zone' => Zone::Urban]);

    $this->get(route('projects.catalog', ['zona' => 'urban']))
        ->assertOk()
        ->assertSee('Ciudad Inventada')
        ->assertDontSee('Campo Inventado');

    Livewire::test('site.project-catalog')
        ->set('zone', 'rural')
        ->set('budget', '-60000000')
        ->call('search')
        ->assertSetStrict('zone', 'rural')
        ->tap(fn ($component) => expect($component->instance()->projects->pluck('name')->all())->toBe([]));
});

it('ignores filter values that are not valid', function (array $query) {
    catalogProject(['name' => 'Campo Inventado']);

    $this->get(route('projects.catalog', $query))->assertOk()->assertSee('Campo Inventado');
})->with([
    'unknown zone' => [['zona' => 'playa']],
    'department that is not a number' => [['departamento' => '1 OR 1=1']],
    'budget not offered' => [['presupuesto' => '-123']],
    'budget that is not a range' => [['presupuesto' => '100000000']],
    'the old price key' => [['precio_hasta' => '50000000']],
    'unknown type' => [['tipo' => 'castle']],
    'a list instead of a value' => [['zona' => ['rural'], 'departamento' => ['1']]],
]);

it('never sends the reservation days or the custom price flag to the site', function () {
    $project = catalogProject(['reservation_days' => 13]);
    Unit::factory()->for($project)->customPrice(123_000)->create(['area_m2' => '1000.00']);

    $component = Livewire::test('site.project-catalog');

    expect(array_keys($component->instance()->projects->first()->getAttributes()))->not->toContain('reservation_days')
        ->and($component->html())->not->toContain('reservation_days')
        ->and($component->html())->not->toContain('price_per_m2_is_custom');
});

it('escapes the texts it shows', function () {
    $amenity = Amenity::factory()->create(['name' => '<b>Piscina</b>']);
    $project = catalogProject(['name' => '<script>alert(1)</script>']);
    $project->amenities()->attach($amenity->id, ['status' => AmenityStatus::Ready->value, 'sort_order' => 1]);

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<b>Piscina</b>', false)
        ->assertSee('&lt;b&gt;Piscina&lt;/b&gt;', false);
});

it('shows on the card up to 4 amenities, only those that exist or are being built', function () {
    // Inactive, so the amenity filter does not list them: only the card could show them.
    $planned = Amenity::factory()->inactive()->create(['name' => 'Lago Inventado']);
    $shown = collect(['Kiosco', 'Piscina', 'Sendero', 'Mirador'])->map(fn (string $name) => Amenity::factory()->inactive()->create(['name' => "{$name} Inventado"]));
    $project = catalogProject();
    catalogUnit($project, 100);
    $project->amenities()->attach([$planned->id => ['status' => AmenityStatus::Planned->value, 'sort_order' => 1]]);
    $shown->each(fn (Amenity $amenity, int $index) => $project->amenities()->attach($amenity->id, [
        'status' => ($index === 1 ? AmenityStatus::UnderConstruction : AmenityStatus::Ready)->value,
        'sort_order' => $index + 2,
    ]));

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="card-amenities"', 'Kiosco Inventado', 'Piscina Inventado', 'Sendero Inventado', 'Mirador Inventado', 'data-test="card-lot-sizes"'], false)
        ->assertDontSee('Lago Inventado')
        ->assertDontSee('data-test="card-more-amenities"', false);
});

it('puts the amenities right under the name, and "+N more" past the fourth', function () {
    $project = catalogProject(['name' => 'Lomas Inventadas', 'summary' => 'Resumen de tarjeta inventado']);
    catalogUnit($project, 100);

    foreach (range(1, 6) as $position) {
        $project->amenities()->attach(Amenity::factory()->inactive()->create(['name' => "Amenidad {$position} Inventada"])->id, [
            'status' => AmenityStatus::Ready->value,
            'sort_order' => $position,
        ]);
    }

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSeeInOrder(['Lomas Inventadas', 'Amenidad 1 Inventada', 'Amenidad 4 Inventada', '+2 más', 'Resumen de tarjeta inventado', 'data-test="card-lot-sizes"', '$ 100.000.000'], false)
        ->assertDontSee('Amenidad 5 Inventada')
        ->assertDontSee('Amenidad 6 Inventada');
});

it('runs the same number of queries for 3 projects as for 12', function () {
    $amenity = Amenity::factory()->create();
    $queriesFor = function (int $projects) use ($amenity): int {
        Project::query()->published()->update(['published_at' => null]);

        foreach (range(1, $projects) as $number) {
            $project = catalogProject(['municipality_id' => catalogMunicipality($number)->id]);
            catalogUnit($project, 100);
            Reservation::factory()->for(catalogUnit($project, 90))->create();
            $project->amenities()->attach($amenity->id, ['status' => AmenityStatus::Ready->value, 'sort_order' => 1]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('projects.catalog', ['departamento' => catalogMunicipality(1)->department_id]))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($queriesFor(3))->toBe($queriesFor(12));
});

it('shows the summary and the lot sizes of the units for sale on each card', function () {
    $project = catalogProject(['name' => 'Lomas Inventadas', 'summary' => 'Resumen de tarjeta inventado']);
    Unit::factory()->for($project)->create(['area_m2' => '400.00', 'price_per_m2' => 100_000]);
    Unit::factory()->for($project)->create(['area_m2' => '800.00', 'price_per_m2' => 100_000]);
    Unit::factory()->for($project)->sold()->create(['area_m2' => '2000.00', 'price_per_m2' => 100_000]);

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSee('Resumen de tarjeta inventado')
        ->assertSee(__('Lots from :from to :to', ['from' => '400', 'to' => '800 m²']));
});

it('offers the size ranges from the configuration', function () {
    config(['catalog.lot_sizes' => [['from' => null, 'to' => 450], ['from' => 450, 'to' => null]]]);

    $this->get(route('projects.catalog'))
        ->assertOk()
        ->assertSee(__('Up to :to m²', ['to' => '450']))
        ->assertSee(__('More than :from m²', ['from' => '450']))
        ->assertDontSee(__(':from to :to m²', ['from' => '300', 'to' => '600']));
});

it('filters by lot size looking only at units for sale', function () {
    $small = catalogProject(['name' => 'Pequeños Inventados']);
    Unit::factory()->for($small)->create(['area_m2' => '300.00', 'price_per_m2' => 100_000]);
    $large = catalogProject(['name' => 'Grandes Inventados']);
    Unit::factory()->for($large)->create(['area_m2' => '300.01', 'price_per_m2' => 100_000]);
    Unit::factory()->for($large)->create(['area_m2' => '1500.00', 'price_per_m2' => 100_000]);
    $sold = catalogProject(['name' => 'Vendidos Inventados']);
    Unit::factory()->for($sold)->sold()->create(['area_m2' => '200.00', 'price_per_m2' => 100_000]);

    expect(catalogNames(['tamano' => '-300']))->toBe(['Pequeños Inventados'])
        ->and(catalogNames(['tamano' => '300-600']))->toBe(['Grandes Inventados'])
        ->and(catalogNames(['tamano' => '1000-']))->toBe(['Grandes Inventados'])
        ->and(catalogNames(['tamano' => '1-2']))->toHaveCount(3);
});

it('needs one same unit to match the size, the type and the budget', function () {
    $project = catalogProject(['name' => 'Mixto Inventado']);
    // A small lot that is cheap and a large lot that is expensive: no single unit is large and cheap.
    Unit::factory()->for($project)->create(['area_m2' => '250.00', 'price_per_m2' => 100_000]);
    Unit::factory()->for($project)->create(['area_m2' => '1200.00', 'price_per_m2' => 250_000]);
    Unit::factory()->for($project)->create(['type' => UnitType::House, 'area_m2' => '1100.00', 'price_per_m2' => 50_000]);

    expect(catalogNames(['tamano' => '1000-', 'presupuesto' => '-100000000']))->toBe(['Mixto Inventado'])
        ->and(catalogNames(['tamano' => '1000-', 'tipo' => 'lot', 'presupuesto' => '-100000000']))->toBe([])
        ->and(catalogNames(['tamano' => '1000-', 'tipo' => 'lot', 'presupuesto' => '250000000-']))->toBe(['Mixto Inventado']);
});
