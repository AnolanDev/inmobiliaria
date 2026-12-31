<?php

use App\Http\Middleware\BlockSearchEnginesOnStaging;
use App\Http\Middleware\DisableLiteSpeedCache;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/*
 * The deployment's web side (E8a-1): staging is protected like production
 * and closed to search engines, LiteSpeed's page cache never keeps a
 * response, and public/.htaccess forces HTTPS.
 */

afterEach(function () {
    // Static flags outlive the application of a test.
    DB::prohibitDestructiveCommands(false);
});

/**
 * @return array<string, bool>
 */
function destructiveCommandsProhibited(): array
{
    $flags = [];

    foreach ([FreshCommand::class, RefreshCommand::class, ResetCommand::class, RollbackCommand::class, WipeCommand::class] as $command) {
        $flags[$command] = (bool) (new ReflectionProperty($command, 'prohibitedFromRunning'))->getValue();
    }

    return $flags;
}

it('protects staging like production: no destructive commands and strong passwords', function (string $environment, bool $protected) {
    app()['env'] = $environment;
    app()->getProvider(AppServiceProvider::class)?->boot();

    $rules = Password::default()->appliedRules();

    expect(array_unique(destructiveCommandsProhibited()))->toBe([FreshCommand::class => $protected])
        ->and($rules['uncompromised'])->toBe($protected)
        ->and($rules['min'])->toBe($protected ? 12 : 8);
})->with([
    'production' => ['production', true],
    'staging' => ['staging', true],
    'local' => ['local', false],
    'testing' => ['testing', false],
]);

describe('on staging', function () {
    beforeEach(function () {
        app()['env'] = 'staging';
    });

    it('closes the whole site in robots.txt and announces no sitemap', function () {
        expect($this->get('/robots.txt')->assertOk()->getContent())->toBe("User-agent: *\nDisallow: /\n");
    });

    it('tells search engines not to index any response', function () {
        $this->get(route('home'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(route('login'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/sitemap.xml')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/robots.txt')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/agentes')->assertRedirect('/asesores')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/no-existe')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    });
});

it('lets search engines index production', function () {
    app()['env'] = 'production';

    $this->get(route('home'))->assertOk()->assertHeaderMissing('X-Robots-Tag');
    $this->get('/sitemap.xml')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    expect($this->get('/robots.txt')->getContent())->toContain("Disallow: /panel\n")->toContain('Sitemap: ');
});

it('keeps every response out of the LiteSpeed page cache', function () {
    $responses = [
        $this->get(route('home'))->assertOk(),
        $this->get(route('login'))->assertOk(),
        $this->get('/sitemap.xml')->assertOk(),
        $this->get('/robots.txt')->assertOk(),
        $this->get('/agentes')->assertRedirect(),
        $this->get('/no-existe')->assertNotFound(),
        $this->actingAs(User::factory()->editor()->create())->get(route('dashboard'))->assertOk(),
    ];

    foreach ($responses as $response) {
        $response->assertHeader('X-LiteSpeed-Cache-Control', 'no-cache');
    }
});

it('runs both headers outside the maintenance check, so the maintenance page gets them too', function () {
    $global = app(Kernel::class)->getGlobalMiddleware();
    $maintenance = array_search(PreventRequestsDuringMaintenance::class, $global, true);

    expect($maintenance)->toBeInt()
        ->and(array_search(DisableLiteSpeedCache::class, $global, true))->toBeLessThan($maintenance)
        ->and(array_search(BlockSearchEnginesOnStaging::class, $global, true))->toBeLessThan($maintenance);
});

it('forces HTTPS, lists no folder and keeps pages out of lscache in public/.htaccess', function () {
    $htaccess = (string) file_get_contents(public_path('.htaccess'));
    $https = "RewriteCond %{HTTPS} !=on\n    RewriteCond %{REQUEST_URI} !^/\\.well-known/\n    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]";

    expect($htaccess)->toContain($https)
        ->toContain('RewriteRule .* - [E=Cache-Control:no-cache]')
        ->toContain('Options -Indexes')
        // HTTPS first: no request reaches the application over plain HTTP.
        ->and(strpos($htaccess, $https))->toBeLessThan(strpos($htaccess, 'RewriteRule ^ index.php [L]'));
});

it('lets browsers keep only the built assets for a year', function () {
    // Never public/build: the quality gate runs without a build. The CI,
    // which builds, checks the copy in public/build/.htaccess.
    $vite = (string) file_get_contents(base_path('vite.config.js'));

    expect((string) file_get_contents(resource_path('build.htaccess')))
        ->toContain('Header set Cache-Control "public, max-age=31536000, immutable"')
        ->and($vite)->toContain("fileName: '.htaccess'")
        ->toContain("source: readFileSync('resources/build.htaccess', 'utf8')")
        ->toContain("apply: 'build'")
        ->toContain("plugins: lazyPlugins(() => [\n        cacheBuiltAssets,")
        ->and((string) file_get_contents(public_path('.htaccess')))->not->toContain('immutable');
});
