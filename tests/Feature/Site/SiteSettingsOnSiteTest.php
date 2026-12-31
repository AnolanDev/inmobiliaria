<?php

use App\Enums\UnitStatus;
use App\Models\Advisor;
use App\Models\PrivacyPolicy;
use App\Models\SiteFigure;
use App\Models\SiteSetting;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/*
 * What the site settings change on the public site (and on the login page
 * and the panel's menu): trade name, logo, icons, cover title, trust
 * figures and the general WhatsApp. Without settings, neutral values.
 */

/**
 * @param  array<string, mixed>  $values
 */
function useSiteSettings(array $values): void
{
    SiteSetting::query()->whereKey(SiteSetting::ID)->update($values);
    SiteSetting::forgetCurrent();
}

function generalChat(string $message): string
{
    return e('https://wa.me/573005551234?text='.rawurlencode($message));
}

it('shows neutral values while nothing is loaded', function () {
    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)
        ->toContain('<title>'.e(config('app.name')).'</title>')
        ->toContain('href="/favicon.ico"')
        ->toContain('Encuentre su <span class="text-dream">lote ideal</span>')
        ->not->toContain('data-test="site-logo"')
        ->not->toContain('data-test="trust-figures"')
        ->not->toContain('wa.me');
});

it('shows the trade name, escaped, in the titles, the header and the footer', function () {
    useSiteSettings(['trade_name' => 'Tierras <b>Inventadas</b> & Co']);
    $escaped = e('Tierras <b>Inventadas</b> & Co');

    expect($this->get(route('projects.catalog'))->assertOk()->getContent())
        ->toContain('<title>'.e(__('Projects')).' - '.$escaped.'</title>')
        ->toContain('aria-label="'.e(__('Home')).': '.$escaped.'"')
        ->toContain('© '.now('America/Bogota')->year.' '.$escaped)
        ->not->toContain('<b>Inventadas</b>');
});

it('shows the logo and the icons once they are loaded', function () {
    Storage::fake('public');
    useSiteSettings(['logo_path' => 'site/logo-inventado.webp', 'logo_width' => 400, 'logo_height' => 100, 'icon_token' => 'tokeninventado']);
    $disk = Storage::disk('public');

    expect($this->get(route('home'))->assertOk()->getContent())
        ->toContain('src="'.$disk->url('site/logo-inventado.webp').'"')
        ->toContain('width="400"')
        ->toContain('href="'.$disk->url('site/icons/tokeninventado-32.png').'" sizes="32x32"')
        ->toContain('rel="apple-touch-icon" href="'.$disk->url('site/icons/tokeninventado-180.png').'"')
        ->not->toContain('href="/favicon.ico"');
});

it('shows the logo for dark backgrounds in the footer, without a plate around it', function () {
    Storage::fake('public');
    useSiteSettings(['trade_name' => 'Tierras Inventadas', 'logo_path' => 'site/logo-inventado.webp', 'logo_width' => 400, 'logo_height' => 100]);

    $withoutDarkLogo = $this->get(route('home'))->assertOk()->getContent();

    expect($withoutDarkLogo)
        ->toContain('data-test="footer-name">Tierras Inventadas</p>')
        ->not->toContain('data-test="footer-logo"')
        ->not->toContain('bg-white px-3 py-2');

    useSiteSettings(['dark_logo_path' => 'site/logo-dark-inventado.webp', 'dark_logo_width' => 400, 'dark_logo_height' => 100]);

    expect($this->get(route('home'))->assertOk()->getContent())
        ->toContain('src="'.Storage::disk('public')->url('site/logo-dark-inventado.webp').'"')
        ->toContain('data-test="footer-logo"')
        ->not->toContain('data-test="footer-name"');
});

it('shows the trade name and the logo on the login page and in the panel menu', function () {
    Storage::fake('public');
    useSiteSettings(['trade_name' => 'Tierras Inventadas', 'logo_path' => 'site/logo-inventado.webp', 'logo_width' => 400, 'logo_height' => 100]);
    $logo = Storage::disk('public')->url('site/logo-inventado.webp');

    $this->get(route('login'))->assertOk()->assertSee('data-test="trade-name">Tierras Inventadas</span>', false)->assertSee($logo, false);

    $this->actingAs(User::factory()->editor()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Tierras Inventadas')
        ->assertSee($logo, false);
});

it('shows the cover title with its highlighted part, escaped', function () {
    useSiteSettings(['hero_title' => 'Su <i>finca</i> inventada', 'hero_highlight' => 'inventada', 'hero_subtitle' => 'Un subtítulo <b>inventado</b>.']);

    expect($this->get(route('home'))->assertOk()->getContent())
        ->toContain('Su &lt;i&gt;finca&lt;/i&gt; <span class="text-dream">inventada</span></h1>')
        ->toContain('Un subtítulo &lt;b&gt;inventado&lt;/b&gt;.')
        ->not->toContain('lote ideal');
});

it('shows the trust figures in their order, only on the home page', function () {
    SiteFigure::query()->create(['value' => '12', 'label' => 'años inventados', 'sort_order' => 2]);
    SiteFigure::query()->create(['value' => '+300', 'label' => 'familias inventadas', 'sort_order' => 1]);

    $this->get(route('home'))->assertOk()->assertSeeInOrder(['familias inventadas', '+300', 'años inventados', '12']);
    $this->get(route('projects.catalog'))->assertOk()->assertDontSee('familias inventadas');
});

it('escapes the trust figures', function () {
    SiteFigure::query()->create(['value' => '<b>+3</b>', 'label' => '<script>familias</script>', 'sort_order' => 1]);

    expect($this->get(route('home'))->assertOk()->getContent())
        ->toContain('&lt;b&gt;+3&lt;/b&gt;')
        ->toContain('&lt;script&gt;familias&lt;/script&gt;')
        ->not->toContain('<script>familias</script>');
});

it('never serializes the general email', function () {
    useSiteSettings(['contact_email' => 'avisos.internos@example.com']);

    expect(SiteSetting::current()->toJson())->not->toContain('avisos.internos');
});

it('offers the general WhatsApp floating on the home page and the catalog, and in the footer', function () {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    $chat = generalChat(__('Hello, I would like information about the projects.'));

    foreach ([route('home'), route('projects.catalog')] as $url) {
        expect($this->get($url)->assertOk()->getContent())
            ->toContain('data-test="general-whatsapp-floating"')
            ->toContain('href="'.$chat.'"')
            ->toContain('rel="noopener noreferrer"');
    }

    $project = catalogProject();

    expect($this->get(route('site.project', $project->slug))->assertOk()->getContent())
        ->toContain('href="'.$chat.'"')
        ->not->toContain('data-test="general-whatsapp-floating"');
});

it('hides the floating WhatsApp buttons while the footer, or the home page block with WhatsApp, is in view', function () {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    $project = catalogProject();

    expect($this->get(route('home'))->assertOk()->getContent())
        ->toContain('<footer id="contacto"')
        ->toContain('<section id="visite-el-terreno"')
        ->toContain('x-data="hideWhenVisible(\'contacto\', \'visite-el-terreno\', \'portada\')"')
        ->toContain('motion-reduce:transition-none');

    expect($this->get(route('site.project', $project->slug))->assertOk()->getContent())
        ->not->toContain('data-test="general-whatsapp-floating"');
});

it('hides the floating WhatsApp while the home page cover, carousel and search, is in view', function () {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    catalogProject();
    $html = (string) $this->get(route('home'))->assertOk()->getContent();
    $cover = (string) str($html)->after('<div id="portada"')->before('data-test="trust-figures"');

    expect($html)->toContain('<div id="portada" data-test="home-cover">')
        ->and($cover)->toContain('data-test="home-cover-slides"')->toContain('data-test="home-search"');
});

/**
 * A page parsed for XPath queries.
 */
function sitePageDom(string $url): DOMXPath
{
    $document = new DOMDocument;
    libxml_use_internal_errors(true);
    $document->loadHTML((string) test()->get($url)->assertOk()->getContent());
    libxml_clear_errors();

    return new DOMXPath($document);
}

it('replaces the floating WhatsApp below 640 px with the phone bar: "Agendar visita" to the home page form (from the catalog, the contact page one) and the general WhatsApp', function () {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
    catalogProject();
    $chat = generalChat(__('Hello, I would like information about the projects.'));

    foreach ([route('home') => '#agendar-visita', route('projects.catalog') => route('site.contact').'#agendar-visita'] as $url => $visit) {
        $xpath = sitePageDom($url);
        $bar = $xpath->query('//*[@data-test="mobile-bar"]')->item(0);
        $floating = $xpath->query('//*[@data-test="general-whatsapp-floating"]')->item(0);

        expect($bar)->not->toBeNull()
            ->and(explode(' ', $bar->getAttribute('class')))->toContain('sm:hidden')->not->toContain('lg:hidden')
            ->and(explode(' ', (string) $floating?->getAttribute('class')))->toContain('hidden')->toContain('sm:block')
            ->and($xpath->query('.//a[@data-test="mobile-bar-visit"]', $bar)->item(0)?->getAttribute('href'))->toBe($visit)
            ->and($xpath->query('.//a[@data-test="whatsapp-bar"]', $bar)->item(0)?->getAttribute('href'))->toBe($chat);
    }
});

it('leaves the phone bar of the home page and the catalog with WhatsApp alone without a published policy', function () {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    catalogProject();

    foreach ([route('home'), route('projects.catalog')] as $url) {
        $bar = (string) str($this->get($url)->assertOk()->getContent())->after('data-test="mobile-bar"')->before('</div>');

        expect($bar)->toContain('data-test="whatsapp-bar"')->not->toContain('data-test="mobile-bar-visit"');
    }
});

it('never shows two WhatsApp buttons on the home page and the catalog: the bar steps aside for the cover, "Camine el terreno" and the footer', function (string $page) {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
    catalogProject();

    $xpath = sitePageDom($page === 'home' ? route('home') : route('projects.catalog'));
    $bar = $xpath->query('//*[@data-test="mobile-bar"]')->item(0);
    preg_match_all("/'([a-z-]+)'/", (string) $bar?->getAttribute('x-data'), $matches);
    // The floating one only shows from 640 px, where the bar is gone.
    $outside = $xpath->query('//a[starts-with(@href, "https://wa.me/")][not(ancestor::*[@data-test="mobile-bar"])][not(ancestor::*[@data-test="general-whatsapp-floating"])]');
    $unguarded = collect(iterator_to_array($outside))->reject(
        fn (DOMElement $link): bool => collect(iterator_to_array($xpath->query('ancestor::*[@id]', $link)))
            ->contains(fn (DOMElement $block): bool => in_array($block->getAttribute('id'), $matches[1], true)),
    );

    expect($matches[1])->toBe(['portada', 'visite-el-terreno', 'contacto'])
        ->and($outside->length)->toBeGreaterThan(0)
        ->and($unguarded)->toBeEmpty();

    if ($page === 'home') {
        expect($xpath->query('//*[@id="portada"]//*[@data-test="home-search"]')->length)->toBe(1)
            ->and($xpath->query('//*[@id="visite-el-terreno"]//a[starts-with(@href, "https://wa.me/")]')->length)->toBe(1);
    }
})->with(['home', 'catalog']);

it('hides the phone bar while any block with a WhatsApp button is in view', function (string $page) {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
    $project = catalogProject();
    $project->advisors()->attach(Advisor::factory()->public()->create(['whatsapp' => '+573001112233'])->id, ['sort_order' => 1]);
    $unit = Unit::factory()->for($project)->create(['status' => UnitStatus::Available]);
    $url = $page === 'project' ? route('site.project', $project->slug) : route('site.unit', ['slug' => $project->slug, 'unit' => $unit->id]);

    $document = new DOMDocument;
    libxml_use_internal_errors(true);
    $document->loadHTML((string) $this->get($url)->assertOk()->getContent());
    libxml_clear_errors();
    $xpath = new DOMXPath($document);
    $bar = $xpath->query('//*[@data-test="mobile-bar"]')->item(0);
    // The ids of the blocks the bar steps aside for, and every other WhatsApp link of the page.
    preg_match_all("/'([a-z-]+)'/", (string) $bar?->getAttribute('x-data'), $matches);
    $outside = $xpath->query('//a[starts-with(@href, "https://wa.me/")][not(ancestor::*[@data-test="mobile-bar"])]');
    $unguarded = collect(iterator_to_array($outside))->reject(
        fn (DOMElement $link): bool => collect(iterator_to_array($xpath->query('ancestor::*[@id]', $link)))
            ->contains(fn (DOMElement $block): bool => in_array($block->getAttribute('id'), $matches[1], true)),
    );

    expect($bar)->not->toBeNull()
        ->and($bar->getAttribute('x-data'))->toStartWith('hideWhenVisible(')
        ->and($outside->length)->toBeGreaterThan(1)
        ->and($unguarded)->toBeEmpty();
})->with(['project', 'unit']);

it('uses the general number on a project page when no advisor has WhatsApp', function () {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    $project = catalogProject(['name' => 'Valle Inventado']);
    $project->advisors()->attach(Advisor::factory()->public()->create(['whatsapp' => null])->id, ['sort_order' => 1]);
    $chat = generalChat(__('Hello, I am interested in the project :project.', ['project' => 'Valle Inventado']));

    expect($this->get(route('site.project', $project->slug))->assertOk()->getContent())
        ->toContain('data-test="general-whatsapp"')
        ->toContain('data-test="whatsapp-bar"')
        ->toContain('href="'.$chat.'"');
});

it('keeps the advisors first when one has WhatsApp', function () {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    $project = catalogProject(['name' => 'Valle Inventado']);
    $project->advisors()->attach(Advisor::factory()->public()->create(['whatsapp' => '+573001112233'])->id, ['sort_order' => 1]);
    $message = rawurlencode(__('Hello, I am interested in the project :project.', ['project' => 'Valle Inventado']));

    expect($this->get(route('site.project', $project->slug))->assertOk()->getContent())
        ->toContain('https://wa.me/573001112233?text='.$message)
        ->not->toContain('https://wa.me/573005551234?text='.$message)
        ->not->toContain('data-test="general-whatsapp"');
});

it('reserves on WhatsApp with the general number when no advisor has one', function () {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    $project = catalogProject(['name' => 'Valle Inventado']);
    $unit = Unit::factory()->for($project)->create(['code' => 'A-07', 'status' => UnitStatus::Available]);
    $chat = generalChat(__('Hello, I want to reserve unit :code of the project :project.', ['code' => 'A-07', 'project' => 'Valle Inventado']));

    expect($this->get(route('site.unit', ['slug' => $project->slug, 'unit' => $unit->id]))->assertOk()->getContent())
        ->toContain('data-test="reserve-on-whatsapp"')
        ->toContain('href="'.$chat.'"');
});

it('never shows the general email on the site', function () {
    useSiteSettings(['contact_email' => 'avisos.internos@example.com', 'whatsapp_number' => '+573005551234']);
    $project = catalogProject();
    $unit = Unit::factory()->for($project)->create();

    foreach ([route('home'), route('projects.catalog'), route('site.project', $project->slug), route('site.unit', ['slug' => $project->slug, 'unit' => $unit->id])] as $url) {
        $this->get($url)->assertOk()->assertDontSee('avisos.internos');
    }
});

it('shows in the footer an icon for each company network with an address, named and opening in a new tab', function () {
    $footer = fn (): string => (string) str((string) $this->get(route('home'))->assertOk()->getContent())->after('<footer')->before('</footer>');

    expect($footer())->not->toContain('data-test="footer-social"');

    useSiteSettings(['instagram_url' => 'https://www.instagram.com/tierras.inventadas', 'linkedin_url' => 'https://www.linkedin.com/company/tierras-inventadas']);
    $html = $footer();

    expect($html)->toContain('data-test="footer-social"')
        ->toContain('href="https://www.instagram.com/tierras.inventadas"')
        ->toContain('aria-label="Instagram (se abre en una pestaña nueva)"')
        ->toContain('aria-label="LinkedIn (se abre en una pestaña nueva)"')
        ->toContain('rel="noopener noreferrer"')
        ->not->toContain('data-test="footer-social-facebook"')
        ->not->toContain('data-test="footer-social-tiktok"')
        // Inline icons: nothing is asked of the networks before a click.
        ->not->toMatch('/<(img|script|iframe)[^>]+(instagram|linkedin)/i');
    expect(strpos($html, 'footer-social-instagram'))->toBeLessThan((int) strpos($html, 'footer-social-linkedin'));
});

it('shows in the footer "Llamar" and "Correo" with the public phone and email, the address and the hours, each one only with its data', function () {
    $footer = fn (): string => (string) str((string) $this->get(route('projects.catalog'))->assertOk()->getContent())->after('<footer')->before('</footer>');

    expect($footer())->not->toContain('data-test="footer-call"')
        ->not->toContain('data-test="footer-email"')
        ->not->toContain('data-test="footer-address"')
        ->not->toContain('data-test="footer-hours"');

    useSiteSettings([
        'trade_name' => 'Tierras Inventadas',
        'public_phone' => '+576015551234',
        'public_email' => 'hola@example.com',
        'office_address' => 'Calle 1 # 2-3, Pueblo <Inventado>',
        'opening_hours' => "Lunes a viernes\nSábados",
    ]);
    $html = $footer();

    expect($html)->toContain('href="tel:+576015551234"')
        ->toContain('aria-label="Llamar a Tierras Inventadas"')
        ->toContain('href="mailto:hola@example.com"')
        ->toContain('aria-label="Enviar un correo a Tierras Inventadas"')
        ->toContain('Calle 1 # 2-3, Pueblo &lt;Inventado&gt;</span></p>')
        ->toContain('<span class="whitespace-pre-line"><span class="sr-only">Horario de atención: </span>Lunes a viernes'."\n".'Sábados</span>')
        // Buttons only: the number and the email as text are for the contact page.
        ->not->toContain('+57 601 555 1234')
        ->not->toContain('>hola@example.com<');

    useSiteSettings(['public_phone' => null, 'opening_hours' => null]);

    expect($footer())->toContain('data-test="footer-email"')->toContain('data-test="footer-address"')
        ->not->toContain('data-test="footer-call"')
        ->not->toContain('data-test="footer-hours"');
});

it('keeps no space after the footer for the floating WhatsApp or the phone bar: both step aside while the footer is in view', function (string $page) {
    useSiteSettings(['whatsapp_number' => '+573005551234']);
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
    $project = catalogProject();
    $unit = Unit::factory()->for($project)->create(['status' => UnitStatus::Available]);

    $url = match ($page) {
        'home' => route('home'),
        'catalog' => route('projects.catalog'),
        'project' => route('site.project', $project->slug),
        'unit' => route('site.unit', ['slug' => $project->slug, 'unit' => $unit->id]),
    };
    $html = (string) $this->get($url)->assertOk()->getContent();

    $afterFooter = (string) str($html)->after('</footer>');
    // The bar is there, and no empty block holds its height (it showed as a white band under the footer).
    expect($html)->toContain('data-test="mobile-bar"')
        ->not->toMatch('/<div class="[^"]*\bh-20\b[^"]*" aria-hidden="true"><\/div>/')
        // Nor a bottom padding on the page that would do the same.
        ->not->toMatch('/<(body|main)\b[^>]*class="[^"]*\b(pb|py|p)-\d/')
        ->and($afterFooter)->not->toContain('aria-hidden="true"></div>');

    // After the footer, only fixed elements (the bar and the floating button, which cover nothing while it is in view) and scripts.
    $document = new DOMDocument;
    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    $afterFooterElements = collect(iterator_to_array((new DOMXPath($document))->query('//footer/following-sibling::*')))
        ->reject(fn (DOMElement $element): bool => $element->tagName === 'script' || in_array('fixed', explode(' ', $element->getAttribute('class')), true));

    expect($afterFooterElements)->toBeEmpty();
})->with(['home', 'catalog', 'project', 'unit']);
