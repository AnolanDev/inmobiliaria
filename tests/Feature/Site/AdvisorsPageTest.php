<?php

use App\Models\Advisor;
use App\Models\Project;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\DB;

/*
 * "Nuestro equipo" (/asesores, E5d): the public advisors only (Ley 1581),
 * the featured ones first with a larger card and then the rest, each group
 * in the manual order; each with the published projects they attend and
 * the buttons WhatsApp, "Llamar" and "Correo", never the number or the
 * address as text. In the menu and the sitemap only with public advisors.
 */

/**
 * Leaves the advisors already in the database out of the page.
 */
function withoutOtherPublicAdvisors(): void
{
    Advisor::query()->update(['is_public' => false, 'featured_slot' => null]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function publicAdvisor(string $name, int $order, array $attributes = []): Advisor
{
    return Advisor::factory()->public()->create(['name' => $name, 'sort_order' => $order, ...$attributes]);
}

function advisorsPage(): string
{
    return (string) test()->get(route('site.advisors'))->assertOk()->getContent();
}

/**
 * The names of the cards of one group of the page, in their order.
 *
 * @return list<string>
 */
function advisorCards(string $html, string $test): array
{
    preg_match_all('/data-test="'.$test.'".*?<h2[^>]*>([^<]+)<\/h2>/s', $html, $matches);

    return array_map('trim', $matches[1]);
}

/**
 * The menu links of a page, as text => address, and the texts marked as
 * the current page.
 *
 * @return array{links: array<string, string>, current: list<string>}
 */
function advisorsMenu(string $url): array
{
    $menu = (string) str((string) test()->get($url)->assertOk()->getContent())->after('id="site-menu"')->before('</nav>');
    preg_match_all('/<a href="([^"]*)"([^>]*)>\s*([^<]*?)\s*<\/a>/', $menu, $matches, PREG_SET_ORDER);
    $links = [];
    $current = [];

    foreach ($matches as [, $href, $attributes, $text]) {
        $links[$text] = $href;

        if (str_contains($attributes, 'aria-current="page"')) {
            $current[] = $text;
        }
    }

    return ['links' => $links, 'current' => $current];
}

beforeEach(function () {
    withoutOtherPublicAdvisors();
});

it('shows only public advisors, the featured ones first and then the rest, each group in the manual order', function () {
    publicAdvisor('Carla Inventada', 3);
    publicAdvisor('Andrés Inventado', 1);
    publicAdvisor('Berta Inventada', 2, ['featured_slot' => 2]);
    publicAdvisor('Diego Inventado', 4, ['featured_slot' => 1]);
    // Authorized once, private now: never on the page.
    Advisor::factory()->create(['name' => 'Elena Privada', 'sort_order' => 0, 'public_authorized_at' => now()->subYear()]);
    // Featured but private: takes a slot, never shows.
    Advisor::factory()->create(['name' => 'Fabio Privado', 'sort_order' => 0, 'featured_slot' => 3]);

    $html = advisorsPage();

    expect(advisorCards($html, 'advisor-card-featured'))->toBe(['Berta Inventada', 'Diego Inventado'])
        ->and(advisorCards($html, 'advisor-card'))->toBe(['Andrés Inventado', 'Carla Inventada'])
        ->and($html)->toContain('<h1')->toContain('Nuestro equipo')
        ->not->toContain('Elena Privada')->not->toContain('Fabio Privado');
});

it('gives every advisor the same card without featured ones', function () {
    publicAdvisor('Andrés Inventado', 1);
    publicAdvisor('Berta Inventada', 2);

    $html = advisorsPage();

    expect(advisorCards($html, 'advisor-card'))->toBe(['Andrés Inventado', 'Berta Inventada'])
        ->and($html)->not->toContain('data-test="advisor-card-featured"')
        ->not->toContain('data-test="advisors-featured"');
});

it('reads the advisors and their projects with their public columns only', function () {
    publicAdvisor('Andrés Inventado', 1, ['user_id' => null, 'legacy_id' => 987_654])->projects()->attach(catalogProject()->id);
    $selects = [];
    DB::listen(function ($query) use (&$selects): void {
        if (str_starts_with($query->sql, 'select')) {
            $selects[] = $query->sql;
        }
    });

    advisorsPage();

    $advisorsQuery = collect($selects)->first(fn (string $sql): bool => str_contains($sql, 'from `advisors`') && str_contains($sql, '`advisors`.`name`'));
    $projectsQuery = collect($selects)->first(fn (string $sql): bool => str_contains($sql, 'from `projects`') && str_contains($sql, '`advisor_project`'));
    expect($advisorsQuery)->not->toBeNull()
        ->and($advisorsQuery)->not->toContain('legacy_id')->not->toContain('user_id')->not->toContain('public_authorized_at')
        ->and($projectsQuery)->not->toBeNull()
        ->and($projectsQuery)->not->toContain('reservation_days')->not->toContain('brochure_path')->not->toContain('`projects`.*');
});

it('lists the published projects each advisor attends, in the order of the site and linked', function () {
    $advisor = publicAdvisor('Andrés Inventado', 1);
    $second = catalogProject(['name' => 'Valle Inventado', 'sort_order' => 2]);
    $first = catalogProject(['name' => 'Altos Inventados', 'sort_order' => 1]);
    $draft = Project::factory()->create(['name' => 'Borrador Inventado']);
    $advisor->projects()->attach([$second->id => ['sort_order' => 1], $first->id => ['sort_order' => 2], $draft->id => ['sort_order' => 3]]);

    $this->get(route('site.advisors'))->assertOk()
        ->assertSeeInOrder(['Atiende:', 'href="'.route('site.project', $first->slug).'"', 'Altos Inventados', 'href="'.route('site.project', $second->slug).'"', 'Valle Inventado'], false)
        ->assertDontSee('Borrador Inventado');
});

it('leaves the projects line out for an advisor without published projects', function () {
    publicAdvisor('Andrés Inventado', 1);

    expect(advisorsPage())->not->toContain('data-test="advisor-projects"');
});

it('offers WhatsApp, "Llamar" and "Correo" only with their data, named for screen readers, never the number or the address as text', function () {
    publicAdvisor('Andrés Inventado', 1, ['whatsapp' => '+573005551111', 'phone' => '+576045552222', 'email' => 'andres.inventado@example.com']);
    publicAdvisor('Berta Inventada', 2, ['whatsapp' => null, 'phone' => null, 'email' => null]);

    $html = advisorsPage();
    $berta = (string) str($html)->after('Berta Inventada')->before('</article>');

    expect($html)
        ->toContain('href="https://wa.me/573005551111?text='.rawurlencode('Hola, Andrés Inventado, quisiera información sobre sus proyectos.').'"')
        ->toContain('aria-label="Escribir a Andrés Inventado por WhatsApp"')
        ->toContain('href="tel:+576045552222"')
        ->toContain('aria-label="Llamar a Andrés Inventado"')
        ->toContain('href="mailto:andres.inventado@example.com"')
        ->toContain('aria-label="Enviar un correo a Andrés Inventado"')
        ->and(strip_tags($html))
        ->not->toContain('604 555 2222')->not->toContain('6045552222')
        ->not->toContain('andres.inventado@example.com')
        ->and($berta)->not->toContain('data-test="advisor-actions"');
});

it('puts WhatsApp across the card and "Llamar" and "Correo" side by side under it, one alone across the card', function (array $contact, bool $sideBySide, bool $secondary) {
    publicAdvisor('Andrés Inventado', 1, ['whatsapp' => '+573005551111', ...$contact]);

    $card = (string) str(advisorsPage())->after('data-test="advisor-card"')->before('</article>');

    expect($card)->toContain('data-test="advisor-whatsapp"')
        ->and(str_contains($card, 'data-test="advisor-secondary-actions"'))->toBe($secondary)
        ->and((bool) preg_match('/class="grid gap-2 grid-cols-2" data-test="advisor-secondary-actions"/', $card))->toBe($sideBySide);

    if ($secondary) {
        expect(strpos($card, 'advisor-whatsapp'))->toBeLessThan((int) strpos($card, 'advisor-secondary-actions'));
    }
})->with([
    'call and mail' => [['phone' => '+576045552222', 'email' => 'andres.inventado@example.com'], true, true],
    'only call' => [['phone' => '+576045552222', 'email' => null], false, true],
    'only mail' => [['phone' => null, 'email' => 'andres.inventado@example.com'], false, true],
    'neither' => [['phone' => null, 'email' => null], false, false],
]);

it('says under the title, only with advisors, who they are', function () {
    expect(advisorsPage())->not->toContain('data-test="advisors-intro"');

    publicAdvisor('Andrés Inventado', 1);

    $this->get(route('site.advisors'))->assertOk()
        ->assertSeeInOrder(['<h1', 'Nuestro equipo', 'Asesores que lo acompañan en cada paso de la compra de su lote.'], false);
});

it('has no floating WhatsApp button: every card has its own', function () {
    SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    publicAdvisor('Andrés Inventado', 1);

    expect(advisorsPage())->not->toContain('data-test="general-whatsapp-floating"')->not->toContain('data-test="mobile-bar"');
});

it('links the advisors page from the menu and the sitemap only while an advisor is public', function () {
    $empty = advisorsPage();

    expect($empty)->toContain('data-test="advisors-empty"')
        ->toContain('Pronto encontrará aquí a nuestro equipo de asesores.')
        ->toContain('href="'.route('projects.catalog').'"')
        ->toContain('<meta name="robots" content="noindex, follow" />')
        ->not->toContain('data-test="menu-advisors"')
        ->and((string) $this->get(route('sitemap'))->getContent())->not->toContain('/asesores');

    publicAdvisor('Andrés Inventado', 1);
    $html = advisorsPage();

    expect($html)->not->toContain('noindex')
        ->toContain('<meta name="description" content="Conozca a nuestro equipo de asesores: escríbales por WhatsApp, llámelos o envíeles un correo." />')
        ->and(advisorsMenu(route('site.advisors')))->toBe([
            'links' => [
                'Inicio' => route('home'),
                'Proyectos' => route('projects.catalog'),
                'Asesores' => route('site.advisors'),
                'Cómo comprar' => route('home').'#como-comprar',
                'Contacto' => route('site.contact'),
            ],
            'current' => ['Asesores'],
        ])
        ->and(advisorsMenu(route('home'))['current'])->toBe(['Inicio'])
        ->and((string) $this->get(route('sitemap'))->getContent())->toContain('<loc>'.config('app.url').'/asesores</loc>');
});

it('carries the breadcrumbs Inicio › Asesores', function () {
    publicAdvisor('Andrés Inventado', 1);

    $html = advisorsPage();
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $jsonLd);
    $list = json_decode($jsonLd[1] ?? '', true);

    $this->get(route('site.advisors'))->assertOk()
        ->assertSeeInOrder(['data-test="breadcrumbs"', 'Inicio', 'aria-current="page"', 'Asesores'], false);
    expect($list['@type'] ?? null)->toBe('BreadcrumbList')
        ->and(array_column($list['itemListElement'] ?? [], 'name'))->toBe(['Inicio', 'Asesores'])
        ->and(array_column($list['itemListElement'] ?? [], 'item'))->toBe([config('app.url'), config('app.url').'/asesores']);
});

it('sends the previous website\'s address /agentes to /asesores for good', function () {
    $this->get('/agentes')->assertStatus(301)->assertRedirect('/asesores');
});

it('runs the same number of queries for 2 advisors as for 8 with several projects', function () {
    $count = function (int $advisors): int {
        withoutOtherPublicAdvisors();
        $projects = collect(range(1, 3))->map(fn () => catalogProject());

        foreach (range(1, $advisors) as $position) {
            publicAdvisor('Asesor Inventado '.$position, $position, ['featured_slot' => $position <= 2 ? $position : null])
                ->projects()->attach($projects->pluck('id')->all());
        }

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        advisorsPage();
        DB::flushQueryLog();

        return $queries;
    };

    $few = $count(2);
    Advisor::query()->update(['featured_slot' => null]);
    $many = $count(8);

    expect($many)->toBe($few);
});
