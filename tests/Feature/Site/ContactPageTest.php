<?php

use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\DB;

/*
 * "Contáctenos" (/contacto, E5e): the company's channels, each one only
 * with its data (the phone and the email also as text), the office address,
 * the opening hours and the networks, and the visit form with the published
 * projects to choose, only with a published privacy policy. Never the
 * internal email for notices. Without anything to show, a notice that is
 * not indexed. All data invented.
 */

/**
 * @param  array<string, mixed>  $values
 */
function contactSettings(array $values): void
{
    SiteSetting::query()->whereKey(SiteSetting::ID)->update($values);
    SiteSetting::forgetCurrent();
}

function contactPolicy(): void
{
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
}

function contactPage(): string
{
    return (string) test()->get(route('site.contact'))->assertOk()->getContent();
}

/**
 * Every company detail loaded, invented.
 *
 * @return array<string, string>
 */
function allContactDetails(): array
{
    return [
        'trade_name' => 'Tierras Inventadas',
        'whatsapp_number' => '+573005551234',
        'public_phone' => '+576015551234',
        'public_email' => 'hola@example.com',
        'office_address' => 'Calle 1 # 2-3, Pueblo <Inventado>',
        'opening_hours' => "Lunes a viernes, 8:00 a 17:00\nSábados, 8:00 a 12:00 <b>",
        'instagram_url' => 'https://www.instagram.com/tierras.inventadas',
        'linkedin_url' => 'https://www.linkedin.com/company/tierras-inventadas',
    ];
}

beforeEach(function () {
    // Whatever the database already holds stays off the page.
    Project::query()->published()->update(['published_at' => null]);
});

it('shows the title, the sentence, the breadcrumbs Inicio › Contacto and its meta tags', function () {
    contactSettings(['whatsapp_number' => '+573005551234']);
    $html = contactPage();
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $jsonLd);
    $list = json_decode($jsonLd[1] ?? '', true);

    expect($html)
        ->toContain('<h1 class="font-display')
        ->toContain('Contáctenos</h1>')
        ->toContain('Escríbanos, llámenos o agende una visita a cualquiera de nuestros proyectos.')
        ->toContain('<meta name="description" content="Escríbanos por WhatsApp, llámenos o agende una visita a nuestros proyectos de lotes." />')
        ->toContain('<link rel="canonical" href="'.config('app.url').'/contacto" />')
        ->not->toContain('noindex')
        ->and($list['itemListElement'] ?? null)->toBe([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => config('app.url')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Contacto', 'item' => config('app.url').'/contacto'],
        ]);

    $this->get(route('site.contact'))
        ->assertSeeInOrder(['data-test="breadcrumbs"', 'Inicio', 'aria-current="page"', 'Contacto'], false);
});

it('shows each channel, the address, the hours and the networks with their data, the phone and the email also as text', function () {
    contactSettings(allContactDetails());
    $html = contactPage();
    $channels = (string) str($html)->after('data-test="contact-channels"')->before('</main>');

    expect($channels)
        ->toContain('href="https://wa.me/573005551234?text='.rawurlencode(__('Hello, I would like information about the projects.')).'"')
        ->toContain('href="tel:+576015551234"')
        ->toContain('aria-label="Llamar a Tierras Inventadas"')
        ->toContain('href="mailto:hola@example.com"')
        ->toContain('aria-label="Enviar un correo a Tierras Inventadas"')
        ->toContain('data-test="contact-phone">+57 601 555 1234</dd>')
        ->toContain('data-test="contact-email">hola@example.com</dd>')
        ->toContain('data-test="contact-address">Calle 1 # 2-3, Pueblo &lt;Inventado&gt;</dd>')
        // The hours keep their line break (shown with whitespace-pre-line) and are escaped.
        ->toContain('whitespace-pre-line" data-test="contact-hours">Lunes a viernes, 8:00 a 17:00'."\n".'Sábados, 8:00 a 12:00 &lt;b&gt;</dd>')
        ->toContain('data-test="contact-social-instagram"')
        ->toContain('aria-label="Instagram (se abre en una pestaña nueva)"')
        ->toContain('data-test="contact-social-linkedin"')
        ->not->toContain('data-test="contact-social-facebook"')
        ->not->toContain('<b>');
});

it('shows only the channels with data', function () {
    contactSettings(['whatsapp_number' => '+573005551234']);
    $channels = (string) str(contactPage())->after('data-test="contact-channels"')->before('</main>');

    expect($channels)->toContain('data-test="contact-whatsapp"')
        ->not->toContain('data-test="contact-call"')
        ->not->toContain('data-test="contact-email"')
        ->not->toContain('data-test="contact-details"')
        ->not->toContain('data-test="contact-social"');

    contactSettings(['whatsapp_number' => null, 'public_email' => 'hola@example.com']);
    $channels = (string) str(contactPage())->after('data-test="contact-channels"')->before('</main>');

    expect($channels)->toContain('data-test="contact-email"')
        ->toContain('data-test="contact-email">hola@example.com</dd>')
        ->not->toContain('data-test="contact-whatsapp"')
        ->not->toContain('data-test="contact-call"')
        ->not->toContain('data-test="contact-phone"')
        ->not->toContain('data-test="contact-address"')
        ->not->toContain('data-test="contact-hours"');
});

it('never shows the internal email for notices', function (?string $publicEmail) {
    contactSettings(['contact_email' => 'avisos.internos@example.com', 'whatsapp_number' => '+573005551234', 'public_email' => $publicEmail]);

    expect(contactPage())->not->toContain('avisos.internos');
})->with(['without a public email' => [null], 'with a public email' => ['hola@example.com']]);

it('offers the visit form with the published projects only, with a published policy', function () {
    catalogProject(['name' => 'Publicado Inventado']);
    Project::factory()->create(['name' => 'Borrador Inventado']);

    expect(contactPage())->not->toContain('data-test="visit-request"');

    contactPolicy();
    $html = contactPage();

    expect($html)->toContain('id="agendar-visita"')
        ->toContain('data-test="visit-request"')
        ->toContain('Publicado Inventado')
        ->not->toContain('Borrador Inventado')
        // With the form and no channel, the page still has something to show.
        ->not->toContain('data-test="contact-channels"')
        ->not->toContain('data-test="contact-empty"')
        ->not->toContain('noindex');
});

it('has no form without published projects, even with a published policy', function () {
    contactSettings(['whatsapp_number' => '+573005551234']);
    contactPolicy();

    expect(contactPage())->not->toContain('id="agendar-visita"')->not->toContain('data-test="header-visit"');
});

it('shows a notice that is not indexed, nor in the sitemap, without any channel nor form, and keeps "Contacto" in the menu', function () {
    contactSettings(['contact_email' => 'avisos.internos@example.com']);
    $html = contactPage();

    expect($html)->toContain('data-test="contact-empty"')
        ->toContain('Pronto encontrará aquí nuestros datos de contacto.')
        ->toContain('href="'.route('projects.catalog').'"')
        ->toContain('<meta name="robots" content="noindex, follow" />')
        ->not->toContain('data-test="contact-intro"')
        ->and((string) str($html)->after('id="site-menu"')->before('</nav>'))->toContain('href="'.route('site.contact').'"')
        ->and((string) $this->get(route('sitemap'))->getContent())->not->toContain('/contacto</loc>');

    contactSettings(['opening_hours' => 'Lunes a viernes']);

    expect(contactPage())->not->toContain('noindex')->not->toContain('data-test="contact-empty"')
        ->and((string) $this->get(route('sitemap'))->getContent())->toContain('<loc>'.config('app.url').'/contacto</loc>');
});

it('lists the contact page in the sitemap with the visit form alone', function () {
    catalogProject();
    contactPolicy();

    expect((string) $this->get(route('sitemap'))->getContent())->toContain('<loc>'.config('app.url').'/contacto</loc>');
});

it('has neither the phone bar nor the floating WhatsApp: the channels are at the top', function () {
    contactSettings(['whatsapp_number' => '+573005551234']);
    catalogProject();
    contactPolicy();

    expect(contactPage())->not->toContain('data-test="mobile-bar"')
        ->not->toContain('data-test="general-whatsapp-floating"');
});

it('runs the same number of queries with few or many projects and details', function () {
    contactPolicy();

    $count = function (int $projects, array $settings): int {
        foreach (range(1, $projects) as $ignored) {
            catalogProject();
        }

        contactSettings($settings);
        DB::flushQueryLog();
        DB::enableQueryLog();
        contactPage();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $few = $count(1, ['whatsapp_number' => '+573005551234']);
    $many = $count(6, allContactDetails());

    expect($many)->toBe($few);
});
