<?php

/*
 * The site menu (Inicio, Proyectos, Cómo comprar, Contacto) marks the
 * current page, only for Inicio and Proyectos; the footer ends with a
 * discreet "Acceso para asesores" to the sign-in screen, which the menu
 * does not carry.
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

it('starts the menu with "Inicio", before "Proyectos"', function () {
    $links = menuLinks(siteChrome(route('projects.catalog'))['menu'])['links'];

    expect(array_keys($links))->toBe(['Inicio', 'Proyectos', 'Cómo comprar', 'Contacto'])
        ->and($links['Inicio'])->toBe(route('home'));
});

it('marks only the current page, and never the anchors', function (string $page, array $current) {
    $project = catalogProject();
    $unit = catalogUnit($project, 100);

    $url = match ($page) {
        'home' => route('home'),
        'catalog' => route('projects.catalog'),
        'filtered catalog' => route('projects.catalog', ['zona' => 'rural']),
        'project' => route('site.project', $project->slug),
        'unit' => route('site.unit', [$project->slug, $unit->id]),
    };

    expect(menuLinks(siteChrome($url)['menu'])['current'])->toBe($current);
})->with([
    'home' => ['home', ['Inicio']],
    'catalog' => ['catalog', ['Proyectos']],
    'catalog with a filter' => ['filtered catalog', ['Proyectos']],
    'project' => ['project', []],
    'unit' => ['unit', []],
]);

it('puts the access for advisors in the footer, not in the menu', function () {
    ['menu' => $menu, 'footer' => $footer] = siteChrome(route('home'));

    expect($footer)->toMatch('/<a href="'.preg_quote(route('login'), '/').'"[^>]*data-test="advisor-access"[^>]*>\s*Acceso para asesores\s*<\/a>/')
        ->and($menu)->not->toContain(route('login'));
});
