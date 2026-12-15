<?php

use App\Models\Advisor;
use App\Models\Municipality;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\Unit;
use App\Support\CatalogFilters;
use Illuminate\Support\Facades\DB;

/*
 * The home page after design v2: the cover (the featured projects in the
 * manual order, rotating when there are several, or the first project of
 * that order) with the search over the catalog, the project cards, the
 * three steps and the "Walk the land" block; and the header's "Agendar
 * visita", which only exists with a published privacy policy.
 */

function homePage(): string
{
    return test()->get(route('home'))->assertOk()->getContent();
}

/**
 * @param  array<string, mixed>  $values
 */
function homeSettings(array $values): void
{
    SiteSetting::query()->whereKey(SiteSetting::ID)->update($values);
    SiteSetting::forgetCurrent();
}

/**
 * The names on the cover's slides, in order.
 *
 * @return list<string>
 */
function coverSlides(): array
{
    preg_match_all('/data-test="home-cover-project">\s*([^<]+?)\s*(?:<span|<\/a>)/', homePage(), $matches);

    return $matches[1];
}

/**
 * A published project (with its cover photo), featured in the given slot.
 *
 * @param  array<string, mixed>  $attributes
 */
function featuredProject(string $name, int $slot, array $attributes = []): Project
{
    return catalogProject(['name' => $name, 'featured_slot' => $slot, ...$attributes]);
}

function publishPolicy(): void
{
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
}

describe('cover', function () {
    beforeEach(function () {
        // Whatever the database already holds stays off the cover.
        Project::query()->update(['published_at' => null, 'featured_slot' => null]);
    });

    it('shows the featured published projects in the manual order, never a featured draft', function () {
        featuredProject('Segundo Inventado', 1, ['sort_order' => 3]);
        featuredProject('Primero Inventado', 2, ['sort_order' => 1]);
        catalogProject(['name' => 'Corriente Inventado', 'sort_order' => 0]);
        Project::factory()->create(['name' => 'Borrador Inventado', 'featured_slot' => 3, 'sort_order' => 2, 'municipality_id' => catalogMunicipality()->id]);

        expect(coverSlides())->toBe(['Primero Inventado', 'Segundo Inventado']);
    });

    it('shows the first published project of the manual order without featured ones', function () {
        catalogProject(['name' => 'Tercero Inventado', 'sort_order' => 3]);
        catalogProject(['name' => 'Primero Inventado', 'sort_order' => 1]);
        Project::factory()->create(['name' => 'Borrador Inventado', 'featured_slot' => 1, 'sort_order' => 0, 'municipality_id' => catalogMunicipality()->id]);

        expect(coverSlides())->toBe(['Primero Inventado']);
    });

    it('rotates only with several featured projects, with dots, a pause button and slides for screen readers', function () {
        featuredProject('Solo Inventado', 1);
        $single = (string) str(homePage())->after('data-test="home-cover"')->before('role="search"');

        expect($single)->not->toContain('coverCarousel')->not->toContain('data-test="cover-controls"')->not->toContain('aria-roledescription');

        featuredProject('Otro Inventado', 2);
        featuredProject('Tercero Inventado', 3);
        $carousel = (string) str(homePage())->after('data-test="home-cover"')->before('role="search"');

        expect($carousel)
            ->toContain('x-data="coverCarousel(3)"')
            ->toContain('aria-roledescription="carrusel"')
            ->toContain('aria-label="Proyectos destacados"')
            ->toContain('aria-label="2 de 3"')
            ->toContain('touch-pan-y')
            ->toContain('aria-label="Pausar el carrusel"')
            ->toContain('aria-label="Ver 2 de 3: Otro Inventado"')
            ->and(substr_count($carousel, 'data-test="cover-dot"'))->toBe(3)
            // Hidden slides are inert until the carousel shows them.
            ->and(substr_count($carousel, ' inert'))->toBe(2);
    });

    it('gives high priority only to the first photo; the others wait for the carousel', function () {
        featuredProject('Primero Inventado', 1, ['sort_order' => 1]);
        featuredProject('Segundo Inventado', 2, ['sort_order' => 2]);

        $slides = explode('data-test="cover-slide"', (string) str(homePage())->after('data-test="home-cover"')->before('data-test="cover-controls"'));

        expect(substr_count($slides[1], 'fetchpriority="high"'))->toBe(1)
            ->and($slides[2])->not->toContain('fetchpriority')
            ->toContain('<template x-if="warmed.includes(1)">')
            ->toContain('loading="lazy"');
    });

    it('shows only the title without published projects: no cover and no search', function () {
        Project::query()->published()->update(['published_at' => null]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="hero-title"', false)
            ->assertDontSee('data-test="home-cover"', false)
            ->assertDontSee('data-test="home-search"', false)
            ->assertSee('Aún no hay proyectos publicados.');
    });
});

describe('search', function () {
    it('offers only the places with published projects, by department', function () {
        $municipality = catalogMunicipality();
        $other = catalogMunicipality(2);
        catalogProject(['municipality_id' => $municipality->id]);
        $empty = Municipality::query()->where('department_id', $municipality->department_id)->whereKeyNot([$municipality->id, $other->id])->firstOrFail();
        Project::factory()->create(['municipality_id' => $empty->id]);
        $department = $municipality->department()->firstOrFail();

        $search = (string) str(homePage())->after('data-test="home-search"')->before('</form>');

        expect($search)
            ->toContain('<optgroup label="'.e($department->name).'">')
            ->toContain('<option value="'.$department->id.'">'.e(__('All of :department', ['department' => $department->name])).'</option>')
            ->toContain('<option value="'.$department->id.'-'.$municipality->id.'">'.e($municipality->name).'</option>')
            ->not->toContain('value="'.$department->id.'-'.$empty->id.'"');
    });

    it('leaves out a department with drafts only', function () {
        $municipality = catalogMunicipality();
        catalogProject(['municipality_id' => $municipality->id]);
        $elsewhere = Municipality::query()->where('department_id', '!=', $municipality->department_id)->firstOrFail();
        Project::factory()->create(['municipality_id' => $elsewhere->id]);

        $search = (string) str(homePage())->after('data-test="home-search"')->before('</form>');

        expect($search)->not->toContain('<optgroup label="'.e($elsewhere->department()->firstOrFail()->name).'">');
    });

    it('goes to the catalog with its own keys, and the size ranges and budgets of the configuration', function () {
        catalogProject();
        config([
            'catalog.lot_sizes' => [['from' => null, 'to' => 450], ['from' => 450, 'to' => null]],
            'catalog.budgets' => [['from' => null, 'to' => 70_000_000], ['from' => 70_000_000, 'to' => null]],
        ]);

        $search = (string) str(homePage())->after('<main')->before('</form>');

        expect($search)
            ->toContain('action="'.route('projects.catalog').'"')
            ->toContain('method="GET"')
            ->toContain('name="departamento" disabled')
            ->toContain('name="municipio" disabled')
            ->toContain('name="tamano"')
            ->toContain('<option value="-450">'.e(__('Up to :to m²', ['to' => '450'])).'</option>')
            ->toContain('<option value="450-">')
            ->toContain('name="presupuesto"')
            ->toContain('<option value="-70000000">'.e(__('Up to :amount', ['amount' => '$ 70.000.000'])).'</option>')
            ->toContain('<option value="70000000-">'.e(__('More than :amount', ['amount' => '$ 70.000.000'])).'</option>');

        expect(array_diff(['departamento', 'municipio', 'tamano', 'presupuesto'], CatalogFilters::KEYS))->toBe([]);
    });
});

describe('projects', function () {
    it('shows on its cards only what the units for sale say', function () {
        $project = catalogProject(['name' => 'Lomas Inventadas']);
        Unit::factory()->for($project)->create(['area_m2' => '400.00', 'price_per_m2' => 100_000]);
        Unit::factory()->for($project)->sold()->create(['area_m2' => '2000.00', 'price_per_m2' => 10_000]);

        $card = (string) str(homePage())->after('data-test="project-card"')->before('</article>');

        expect($card)->toContain('Lomas Inventadas')->toContain('$ 40.000.000')->toContain('400 m²')
            ->not->toContain('$ 20.000.000')->not->toContain('2.000 m²');
    });

    it('runs the same number of queries for 3 published projects as for 12, and for 1 featured as for 5', function () {
        homeSettings(['whatsapp_number' => '+573005551234']);
        publishPolicy();
        $queriesFor = function (int $projects, int $featured): int {
            Project::query()->update(['published_at' => null, 'featured_slot' => null]);

            foreach (range(1, $projects) as $number) {
                catalogUnit(catalogProject(['municipality_id' => catalogMunicipality($number)->id, 'featured_slot' => $number <= $featured ? $number : null]), 100);
            }

            SiteSetting::forgetCurrent();
            PrivacyPolicy::forgetCurrent();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('home'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        expect($queriesFor(3, 1))->toBe($queriesFor(12, 5));
    });
});

describe('Agendar visita', function () {
    it('does not exist without a published policy: neither the header button, nor the one in the menu, nor the forms', function () {
        $project = catalogProject();
        $unit = catalogUnit($project, 100);
        PrivacyPolicy::factory()->create();

        foreach ([route('home'), route('projects.catalog'), route('site.contact'), route('site.project', $project->slug), route('site.unit', [$project->slug, $unit->id])] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('data-test="header-visit"', false)
                ->assertDontSee('data-test="menu-visit"', false)
                ->assertDontSee('data-test="visit-request"', false);
        }
    });

    it('does not exist without published projects, since no page has the form then', function () {
        Project::query()->published()->update(['published_at' => null]);
        publishPolicy();

        foreach ([route('home'), route('projects.catalog'), route('site.contact'), route('site.privacy-policy')] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('data-test="header-visit"', false)
                ->assertDontSee('id="agendar-visita"', false);
        }
    });

    it('leads to the form of the same page, or to the one of the contact page', function () {
        $project = catalogProject();
        $unit = catalogUnit($project, 100);
        publishPolicy();

        $button = fn (string $url): string => (string) str($this->get($url)->assertOk()->getContent())->after('<header')->before('</header>');

        foreach ([route('home'), route('site.contact'), route('site.project', $project->slug), route('site.unit', [$project->slug, $unit->id])] as $url) {
            expect($button($url))->toContain('href="#agendar-visita"');
            $this->get($url)->assertSee('id="agendar-visita"', false);
        }

        Advisor::factory()->public()->create();

        foreach ([route('projects.catalog'), route('site.advisors'), route('site.privacy-policy')] as $url) {
            expect($button($url))->toContain('href="'.route('site.contact').'#agendar-visita"');
        }
    });

    it('puts the form with the project selector and the general WhatsApp in "Walk the land"', function () {
        catalogProject(['name' => 'Publicado Inventado']);
        homeSettings(['whatsapp_number' => '+573005551234']);
        publishPolicy();

        $block = (string) str(homePage())->after('data-test="walk-the-land"')->before('<footer');

        expect($block)
            ->toContain('data-test="visit-request"')
            ->toContain('Publicado Inventado')
            ->toContain('https://wa.me/573005551234');
    });

    it('leaves "Walk the land" with WhatsApp alone without a policy, and leaves it out without either', function () {
        catalogProject();

        expect(homePage())->not->toContain('data-test="walk-the-land"');

        homeSettings(['whatsapp_number' => '+573005551234']);

        expect(homePage())->toContain('data-test="walk-the-land"')->not->toContain('data-test="visit-request"');
    });
});

it('names the visit in the second of the three steps', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder(['Comprar su lote en tres pasos', '01', 'Elija su proyecto', '02', 'Visite el terreno o escríbanos por WhatsApp', '03', 'Separe su unidad']);
});
