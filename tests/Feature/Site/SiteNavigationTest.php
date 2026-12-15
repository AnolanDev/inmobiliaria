<?php

use App\Models\Advisor;
use App\Models\PrivacyPolicy;
use App\Models\SiteSetting;
use App\Models\Unit;
use Illuminate\Support\Facades\File;

/*
 * The site menu (Inicio, Proyectos, Asesores while an advisor is public,
 * Cómo comprar, Contacto) marks the current page, never the anchor; the
 * footer ends with a discreet "Acceso para asesores" to the sign-in screen,
 * which the menu does not carry.
 */

/**
 * The menu and the footer of a public page.
 *
 * @return array{menu: string, footer: string}
 */
function siteChrome(string $url): array
{
    $html = (string) test()->get($url)->assertOk()->getContent();

    return [
        'menu' => (string) str($html)->after('id="site-menu"')->before('</nav>'),
        'footer' => (string) str($html)->after('<footer')->before('</footer>'),
    ];
}

/**
 * The menu links in their order, as text => address, and the texts of
 * those marked as the current page.
 *
 * @return array{links: array<string, string>, current: list<string>}
 */
function menuLinks(string $menu): array
{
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

it('starts the menu with "Inicio", before "Proyectos", and offers "Asesores" only while an advisor is public', function () {
    Advisor::query()->update(['is_public' => false]);
    $links = menuLinks(siteChrome(route('projects.catalog'))['menu'])['links'];

    expect(array_keys($links))->toBe(['Inicio', 'Proyectos', 'Cómo comprar', 'Contacto'])
        ->and($links['Inicio'])->toBe(route('home'))
        ->and($links['Cómo comprar'])->toBe(route('home').'#como-comprar')
        ->and($links['Contacto'])->toBe(route('site.contact'));

    Advisor::factory()->public()->create();
    $links = menuLinks(siteChrome(route('projects.catalog'))['menu'])['links'];

    expect(array_keys($links))->toBe(['Inicio', 'Proyectos', 'Asesores', 'Cómo comprar', 'Contacto'])
        ->and($links['Asesores'])->toBe(route('site.advisors'));
});

it('marks only the current page, and never the anchor', function (string $page, array $current) {
    $project = catalogProject();
    $unit = catalogUnit($project, 100);

    $url = match ($page) {
        'home' => route('home'),
        'catalog' => route('projects.catalog'),
        'filtered catalog' => route('projects.catalog', ['zona' => 'rural']),
        'project' => route('site.project', $project->slug),
        'unit' => route('site.unit', [$project->slug, $unit->id]),
        'contact' => route('site.contact'),
    };

    expect(menuLinks(siteChrome($url)['menu'])['current'])->toBe($current);
})->with([
    'home' => ['home', ['Inicio']],
    'catalog' => ['catalog', ['Proyectos']],
    'catalog with a filter' => ['filtered catalog', ['Proyectos']],
    'project' => ['project', []],
    'unit' => ['unit', []],
    'contact' => ['contact', ['Contacto']],
]);

it('puts the access for advisors in the footer, not in the menu', function () {
    ['menu' => $menu, 'footer' => $footer] = siteChrome(route('home'));

    expect($footer)->toMatch('/<a href="'.preg_quote(route('login'), '/').'"[^>]*data-test="advisor-access"[^>]*>\s*Acceso para asesores\s*<\/a>/')
        ->and($menu)->not->toContain(route('login'));
});

it('marks "Proyectos" as the current section on the project and unit pages, never as the current page', function (string $page) {
    $project = catalogProject();
    $unit = catalogUnit($project, 100);
    $url = $page === 'project' ? route('site.project', $project->slug) : route('site.unit', [$project->slug, $unit->id]);

    $menu = siteChrome($url)['menu'];

    expect($menu)->toMatch('/<a href="'.preg_quote(route('projects.catalog'), '/').'"[^>]*aria-current="true"[^>]*>\s*Proyectos\s*<\/a>/')
        ->and(substr_count($menu, 'aria-current="'))->toBe(1);
})->with(['project', 'unit']);

/**
 * The breadcrumbs of a page, in order, as [text, address]; the address is
 * null for the current page, which must be the only one marked.
 *
 * @return list<array{0: string, 1: string|null}>
 */
function breadcrumbItems(string $html): array
{
    $nav = (string) str($html)->after('data-test="breadcrumbs"')->before('</nav>');
    preg_match_all('/<li[^>]*>(.*?)<\/li>/s', $nav, $items);

    return collect($items[1])->map(function (string $item): array {
        if (preg_match('/<a href="([^"]+)"[^>]*>\s*(.*?)\s*<\/a>/s', $item, $link) === 1) {
            return [html_entity_decode($link[2], ENT_QUOTES), html_entity_decode($link[1], ENT_QUOTES)];
        }

        preg_match('/<span aria-current="page"[^>]*>\s*(.*?)\s*<\/span>/s', $item, $current);

        return [html_entity_decode($current[1] ?? '', ENT_QUOTES), null];
    })->all();
}

/**
 * The BreadcrumbList of a page, decoded.
 *
 * @return array<string, mixed>
 */
function breadcrumbList(string $html): array
{
    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $script);

    return json_decode($script[1] ?? 'null', true, flags: JSON_THROW_ON_ERROR) ?? [];
}

it('leads from the home page to the project and the unit through the breadcrumbs, the last one being the page', function () {
    $project = catalogProject(['name' => 'Valle Inventado']);
    $unit = Unit::factory()->for($project)->create(['code' => 'A-07']);

    $projectPage = (string) $this->get(route('site.project', $project->slug))->assertOk()->getContent();
    $unitPage = (string) $this->get(route('site.unit', [$project->slug, $unit->id]))->assertOk()->getContent();

    expect(breadcrumbItems($projectPage))->toBe([
        ['Inicio', route('home')],
        ['Proyectos', route('projects.catalog')],
        ['Valle Inventado', null],
    ])->and(breadcrumbItems($unitPage))->toBe([
        ['Inicio', route('home')],
        ['Proyectos', route('projects.catalog')],
        ['Valle Inventado', route('site.project', $project->slug)],
        ['Lote A-07', null],
    ])->and(substr_count((string) str($unitPage)->after('data-test="breadcrumbs"')->before('</nav>'), 'aria-current="'))->toBe(1);
});

it('describes the breadcrumbs as a BreadcrumbList with the addresses of APP_URL, whatever the host of the request', function () {
    $project = catalogProject(['name' => 'Valle Inventado']);
    $unit = Unit::factory()->for($project)->create(['code' => 'A-07']);
    $root = rtrim(config()->string('app.url'), '/');

    $html = (string) $this->get('http://alias.example.com/proyectos/'.$project->slug.'/unidades/'.$unit->id.'?estado=available')->assertOk()->getContent();

    expect(breadcrumbList($html))->toBe([
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => $root],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Proyectos', 'item' => $root.'/proyectos'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => 'Valle Inventado', 'item' => $root.'/proyectos/'.$project->slug],
            ['@type' => 'ListItem', 'position' => 4, 'name' => 'Lote A-07', 'item' => $root.'/proyectos/'.$project->slug.'/unidades/'.$unit->id],
        ],
    ]);
});

it('keeps a project name from closing the structured data script', function () {
    $project = catalogProject(['name' => '</script><script>alert(1)</script>']);

    $html = (string) $this->get(route('site.project', $project->slug))->assertOk()->getContent();

    expect($html)->not->toContain('</script><script>alert(1)')
        ->and(breadcrumbList($html)['itemListElement'][2]['name'])->toBe('</script><script>alert(1)</script>');
});

it('gives the phone bar\'s buttons their shorter side padding, through the button\'s padding parameter', function () {
    PrivacyPolicy::factory()->published()->create();
    SiteSetting::query()->whereKey(SiteSetting::ID)->update(['whatsapp_number' => '+573005551234']);
    $project = catalogProject();
    $html = (string) $this->get(route('site.project', $project->slug))->assertOk()->getContent();

    foreach (['mobile-bar-visit', 'whatsapp-bar'] as $button) {
        preg_match('/<a[^>]*class="([^"]*)"[^>]*data-test="'.$button.'"/', $html, $match);
        $classes = explode(' ', $match[1] ?? '');

        expect($classes)->toContain('px-4')->not->toContain('px-6');
    }
});

it('never pads a site button with a class: px-* only goes through its padding parameter', function () {
    $offenders = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        preg_match_all('/<x-site\.button\b(.*?)>/s', $file->getContents(), $tags);

        foreach ($tags[1] as $attributes) {
            if (preg_match('/(?<![:\w-])class="[^"]*(?<![\w-])(?:[a-z]+:)*p[xlrse]?-/', $attributes)) {
                $offenders[] = $file->getRelativePathname();
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('names the menu button "Menú", an icon alone below 640 px, with its state and a 44 px touch area', function () {
    $html = (string) $this->get(route('home'))->assertOk()->getContent();
    preg_match('/<button[^>]*data-test="menu-button"[^>]*>(.*?)<\/button>/s', $html, $button);

    expect($button[0] ?? '')
        ->toContain('aria-label="Menú"')
        ->toContain('aria-expanded="false"')
        ->toContain('x-bind:aria-expanded="menu"')
        ->toContain('aria-controls="site-menu"')
        ->toContain('size-11')
        ->and($button[1] ?? '')->toContain('<svg')->toContain('<span class="hidden sm:inline">Menú</span>');
});

it('keeps the logo whole and, below 640 px, moves "Agendar visita" to the top of the menu as a button', function () {
    PrivacyPolicy::factory()->published()->create();
    catalogProject();
    $html = (string) $this->get(route('home'))->assertOk()->getContent();
    $menu = siteChrome(route('home'))['menu'];

    expect($html)->toMatch('/<a href="[^"]*" class="[^"]*\bshrink-0\b[^"]*"[^>]*data-test="header-logo"/')
        ->toMatch('/<div class="hidden shrink-0 sm:block">\s*<a href="#agendar-visita"[^>]*data-test="header-visit"/')
        ->and(trim((string) str($menu)->after('>')))->toStartWith('<a href="#agendar-visita"')
        ->and($menu)->toMatch('/<a href="#agendar-visita" class="[^"]*\bsm:hidden\b[^"]*" data-test="menu-visit">\s*Agendar visita\s*<\/a>/');
});
