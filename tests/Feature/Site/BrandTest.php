<?php

use App\Models\User;

/*
 * The brand replaces the starter kit's: no Laravel logo, fonts served from
 * the site itself (never Google Fonts or Bunny) and a panel that starts
 * light instead of being forced dark.
 */

it('shows no Laravel logo in the panel, the login or the favicon', function () {
    $logoPath = 'M17.2 5.633';

    $this->get(route('login'))->assertOk()->assertDontSee($logoPath, false);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee($logoPath, false);

    expect(file_get_contents(public_path('favicon.svg')))->not->toContain('M162.041 38.7592');
});

it('never loads fonts from Google Fonts or Bunny', function () {
    $external = ['fonts.googleapis.com', 'fonts.gstatic.com', 'fonts.bunny.net', 'laravel-vite-plugin/fonts'];
    $files = [base_path('vite.config.js'), ...array_map(
        fn (SplFileInfo $file): string => $file->getPathname(),
        iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path(), FilesystemIterator::SKIP_DOTS))),
    )];

    foreach ($files as $file) {
        foreach ($external as $source) {
            expect(file_get_contents($file))->not->toContain($source);
        }
    }

    $pages = [
        $this->get(route('home'))->getContent(),
        $this->get(route('login'))->getContent(),
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->getContent(),
    ];

    foreach ($pages as $html) {
        foreach ($external as $source) {
            expect($html)->not->toContain($source);
        }
    }
});

it('does not force the dark mode on the panel or the login', function () {
    $this->get(route('login'))->assertOk()->assertDontSee('class="dark"', false);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('class="dark"', false)
        ->assertSee('panel.appearance.system', false);
});
