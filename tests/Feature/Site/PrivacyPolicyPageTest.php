<?php

use App\Models\PrivacyPolicy;
use Illuminate\Support\Carbon;

/*
 * The public privacy policy page: the version in force (the latest
 * published, never a draft), its text without HTML nor unsafe links, and
 * the fixed section on third-party services. Without a published version
 * there is no page and no footer link.
 */

it('does not exist while no version is published', function () {
    PrivacyPolicy::factory()->create(['body' => 'Borrador inventado.']);

    $this->get(route('site.privacy-policy'))->assertNotFound();
    $this->get(route('home'))->assertOk()->assertDontSee('data-test="privacy-policy-link"', false);
});

it('shows the latest published version with its date in Bogota', function () {
    Carbon::setTestNow('2026-12-08 04:30:00');
    PrivacyPolicy::factory()->published()->create(['version' => 1, 'body' => 'Texto viejo inventado.']);
    PrivacyPolicy::factory()->published()->create(['version' => 2, 'body' => 'Texto vigente inventado.']);
    PrivacyPolicy::factory()->create(['version' => 3, 'body' => 'Borrador sin publicar.']);

    $this->get(route('site.privacy-policy'))
        ->assertOk()
        ->assertSee(__('Version :version, published on :date', ['version' => 2, 'date' => '07/12/2026']))
        ->assertSee('Texto vigente inventado.')
        ->assertDontSee('Texto viejo inventado.')
        ->assertDontSee('Borrador sin publicar.');
});

it('links the policy from the footer of every public page once published', function () {
    PrivacyPolicy::factory()->published()->create();

    foreach ([route('home'), route('projects.catalog'), route('site.privacy-policy')] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('href="'.route('site.privacy-policy').'"', false)
            ->assertSee(__('Data processing policy'));
    }
});

it('shows the text without HTML nor unsafe links', function () {
    PrivacyPolicy::factory()->published()->create([
        'body' => "## Finalidad inventada\n\n<script>alert(1)</script>\n\nTexto con <img src=x onerror=alert(1)> en línea.\n\n[Clic](javascript:alert(1)) [Correo](mailto:titular@example.com)",
    ]);

    $html = $this->get(route('site.privacy-policy'))->assertOk()->getContent();

    expect($html)
        ->toContain('<h2>Finalidad inventada</h2>')
        ->toContain('href="mailto:titular@example.com"')
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('onerror')
        ->not->toContain('javascript:alert');
});

it('shows no image of the text, only its alternative text', function () {
    PrivacyPolicy::factory()->published()->create([
        'body' => 'Responsable: ![Sello inventado](https://imagenes.example.com/sello.png)',
    ]);

    expect($this->get(route('site.privacy-policy'))->assertOk()->getContent())
        ->toContain('Responsable: Sello inventado')
        ->not->toContain('imagenes.example.com');
});

it('explains the third-party services that start with a click', function () {
    PrivacyPolicy::factory()->published()->create();

    $this->get(route('site.privacy-policy'))
        ->assertOk()
        ->assertSee('data-test="third-party-services"', false)
        ->assertSee('OpenStreetMap')
        ->assertSee('YouTube')
        ->assertSee('Vimeo')
        ->assertSee('WhatsApp')
        ->assertSee(__('Show map'))
        ->assertSee(__('Play video'));
});
