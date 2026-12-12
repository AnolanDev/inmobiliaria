<?php

use App\Models\Municipality;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\Unit;
use App\Support\CatalogFilters;
use Illuminate\Support\Facades\DB;

/*
 * The home page after design v2: the cover of the featured project (or of
 * the last published one) with the search over the catalog, the project
 * cards, the three steps and the "Walk the land" block; and the header's
 * "Agendar visita", which only exists with a published privacy policy.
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

function publishPolicy(): void
{
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
}

describe('cover', function () {
    it('shows the featured project while it is published, or else the last published one', function () {
        $featured = catalogProject(['name' => 'Destacado Inventado', 'published_at' => now()->subWeek()]);
        catalogProject(['name' => 'Reciente Inventado', 'published_at' => now()->subDay()]);
        Project::factory()->create(['name' => 'Borrador Inventado', 'municipality_id' => catalogMunicipality()->id]);
        $cover = fn (): string => (string) str(homePage())->after('data-test="home-cover-project"')->before('</a>');

        expect($cover())->toContain('Reciente Inventado');

        homeSettings(['featured_project_id' => $featured->id]);
        expect($cover())->toContain('Destacado Inventado');

        $featured->forceFill(['published_at' => null])->save();
        expect($cover())->toContain('Reciente Inventado')->not->toContain('Borrador Inventado');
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

    it('runs the same number of queries for 3 published projects as for 12', function () {
        homeSettings(['whatsapp_number' => '+573005551234']);
        publishPolicy();
        $queriesFor = function (int $projects): int {
            Project::query()->published()->update(['published_at' => null]);

            foreach (range(1, $projects) as $number) {
                catalogUnit(catalogProject(['municipality_id' => catalogMunicipality($number)->id]), 100);
            }

            SiteSetting::forgetCurrent();
            PrivacyPolicy::forgetCurrent();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('home'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        expect($queriesFor(3))->toBe($queriesFor(12));
    });
});

describe('Agendar visita', function () {
    it('does not exist without a published policy: neither the header button nor the forms', function () {
        $project = catalogProject();
        $unit = catalogUnit($project, 100);
        PrivacyPolicy::factory()->create();

        foreach ([route('home'), route('projects.catalog'), route('site.project', $project->slug), route('site.unit', [$project->slug, $unit->id])] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('data-test="header-visit"', false)
                ->assertDontSee('data-test="visit-request"', false);
        }
    });

    it('does not exist without published projects, since the home page has no form then', function () {
        Project::query()->published()->update(['published_at' => null]);
        publishPolicy();

        foreach ([route('home'), route('projects.catalog'), route('site.privacy-policy')] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('data-test="header-visit"', false)
                ->assertDontSee('id="agendar-visita"', false);
        }
    });

    it('leads to the form of the same page, or to the one of the home page', function () {
        $project = catalogProject();
        $unit = catalogUnit($project, 100);
        publishPolicy();

        $button = fn (string $url): string => (string) str($this->get($url)->assertOk()->getContent())->after('<header')->before('</header>');

        foreach ([route('home'), route('site.project', $project->slug), route('site.unit', [$project->slug, $unit->id])] as $url) {
            expect($button($url))->toContain('href="#agendar-visita"');
            $this->get($url)->assertSee('id="agendar-visita"', false);
        }

        foreach ([route('projects.catalog'), route('site.privacy-policy')] as $url) {
            expect($button($url))->toContain('href="'.route('home').'#agendar-visita"');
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
