<?php

use App\Models\PrivacyPolicy;
use App\Models\Reservation;
use App\Models\SiteSetting;
use App\Models\Unit;
use App\Models\User;
use App\Support\CatalogFilters;
use App\Support\Format;
use Illuminate\Support\Facades\DB;

/*
 * Meta tags of the public pages, noindex where nothing should be indexed,
 * and sitemap.xml and robots.txt with absolute addresses from APP_URL.
 */

/**
 * @return array<string, string> the meta tags of a page by name or property, plus "canonical"
 */
function metaTags(string $html): array
{
    preg_match_all('/<meta (?:name|property)="([^"]+)" content="([^"]*)"/', $html, $matches, PREG_SET_ORDER);
    $tags = collect($matches)->mapWithKeys(fn (array $match): array => [$match[1] => html_entity_decode($match[2], ENT_QUOTES)])->all();

    preg_match('/<link rel="canonical" href="([^"]+)"/', $html, $canonical);
    $tags['canonical'] = html_entity_decode($canonical[1] ?? '');

    return $tags;
}

describe('meta tags', function () {
    it('describes a project with its plain description and its cover as an absolute image', function () {
        SiteSetting::query()->whereKey(SiteSetting::ID)->update(['trade_name' => 'Tierras Inventadas']);
        $project = catalogProject(['name' => 'Altos Inventados', 'description' => "**Lotes** campestres & <b>vista</b> al lago.\n\n".str_repeat('Texto inventado. ', 30)]);
        $cover = $project->cover()->sole();

        $tags = metaTags($this->get(route('site.project', $project->slug).'?estado=available')->assertOk()->getContent());

        expect($tags)
            ->toMatchArray([
                'canonical' => route('site.project', $project->slug),
                'og:url' => route('site.project', $project->slug),
                'og:type' => 'website',
                'og:site_name' => 'Tierras Inventadas',
                'og:locale' => 'es_CO',
                'og:title' => 'Altos Inventados',
                'og:image' => url($cover->webUrl()),
                'twitter:card' => 'summary_large_image',
            ])
            ->and($tags['description'])->toStartWith('Lotes campestres & vista al lago. Texto inventado.')
            ->and(mb_strlen($tags['description']))->toBeLessThanOrEqual(163)
            ->and($tags['og:description'])->toBe($tags['description'])
            ->and($tags['og:image'])->toStartWith('http')
            ->and($tags)->not->toHaveKey('robots');
    });

    it('describes a project without description by its place', function () {
        $project = catalogProject(['name' => 'Altos Inventados', 'description' => null]);
        $project->load('municipality.department');

        expect(metaTags($this->get(route('site.project', $project->slug))->getContent())['description'])
            ->toBe('Altos Inventados en '.$project->municipality?->name.', '.$project->municipality?->department->name);
    });

    it('keeps the canonical under APP_URL when the request comes through another host', function () {
        $project = catalogProject();

        $tags = metaTags($this->get('http://alias.example.com/proyectos/'.$project->slug.'?estado=available')->assertOk()->getContent());

        expect($tags['canonical'])->toBe(rtrim(config()->string('app.url'), '/').'/proyectos/'.$project->slug)
            ->and($tags['og:url'])->toBe($tags['canonical']);
    });

    it('escapes the texts of the meta tags', function () {
        $project = catalogProject(['name' => 'Lote "<script>alert(1)</script>"', 'description' => 'Texto "con comillas" <script>alert(2)</script>']);

        expect($this->get(route('site.project', $project->slug))->assertOk()->getContent())
            ->toContain('content="Lote &quot;&lt;script&gt;alert(1)&lt;/script&gt;&quot;"')
            ->not->toContain('<script>alert(1)</script>')
            ->not->toContain('<script>alert(2)</script>');
    });

    it('describes a unit with its area, and its price only when shown', function () {
        $project = catalogProject(['name' => 'Valle Inventado']);
        $available = catalogUnit($project, 80);
        $sold = Unit::factory()->for($project)->sold()->create(['code' => 'V-9', 'area_m2' => '500.00', 'price_per_m2' => 70_000]);

        $availableTags = metaTags($this->get(route('site.unit', [$project->slug, $available->id]))->getContent());
        $soldTags = metaTags($this->get(route('site.unit', [$project->slug, $sold->id]))->getContent());

        expect($availableTags['og:image'])->toBe(url((string) $project->cover?->webUrl()))
            ->and($availableTags['description'])->toContain('1.000 m²')->toContain('Valle Inventado')->toContain(Format::money(80_000_000))
            ->and($soldTags['description'])->toContain('500 m²')->not->toContain('$')
            ->and($soldTags['canonical'])->toBe(route('site.unit', [$project->slug, $sold->id]));
    });

    it('uses the logo as image on the home page, and none without logo', function () {
        expect(metaTags($this->get(route('home'))->getContent()))->not->toHaveKey('og:image')
            ->toMatchArray(['twitter:card' => 'summary', 'description' => (new SiteSetting)->heroSubtitle()]);

        SiteSetting::query()->whereKey(SiteSetting::ID)->update(['logo_path' => 'site/logo-inventado.webp', 'logo_width' => 400, 'logo_height' => 100]);
        SiteSetting::forgetCurrent();

        expect(metaTags($this->get(route('home'))->getContent())['og:image'])->toEndWith('/site/logo-inventado.webp')->toStartWith('http');
    });

    it('keeps a catalog with filters out of the index, with the unfiltered canonical', function (string $routeName) {
        $plain = metaTags($this->get(route($routeName))->getContent());
        $paged = metaTags($this->get(route($routeName).'?pagina=2&utm_source=inventado&fbclid=abc')->getContent());
        $filtered = metaTags($this->get(route($routeName).'?zona=rural&pagina=2')->getContent());

        expect($plain)->not->toHaveKey('robots')
            ->and($paged)->not->toHaveKey('robots')
            ->and($filtered['robots'])->toBe('noindex, follow')
            ->and($filtered['canonical'])->toBe(route($routeName));
    })->with(['home', 'projects.catalog']);

    it('knows every filter of the catalog', function () {
        preg_match_all("/#\\[Url\\(as: '([a-z_]+)'/", (string) file_get_contents(resource_path('views/components/site/⚡project-catalog.blade.php')), $matches);

        expect($matches[1])->toEqualCanonicalizing(CatalogFilters::KEYS);
    });

    it('keeps the panel and the sign-in screens out of the index', function () {
        expect(metaTags($this->get(route('login'))->assertOk()->getContent())['robots'])->toBe('noindex, nofollow')
            ->and(metaTags($this->actingAs(User::factory()->editor()->create())->get(route('dashboard'))->assertOk()->getContent())['robots'])->toBe('noindex, nofollow');
    });
});

describe('sitemap', function () {
    it('lists the public pages, published projects and their units for sale or reserved', function () {
        $project = catalogProject();
        $forSale = catalogUnit($project, 50);
        $reserved = catalogUnit($project, 60);
        Reservation::factory()->for($reserved)->create();
        $sold = Unit::factory()->for($project)->sold()->create();
        $blocked = Unit::factory()->for($project)->blocked()->create();
        $draft = catalogProject(['published_at' => null]);
        $draftUnit = catalogUnit($draft, 40);

        $response = $this->get(route('sitemap'))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string((string) $response->getContent());

        expect($xml)->not->toBeFalse();

        $locations = [];

        foreach ($xml->url as $url) {
            $locations[] = (string) $url->loc;
        }

        expect($locations)
            ->toContain(route('home'), route('projects.catalog'), route('site.project', $project->slug))
            ->toContain(route('site.unit', [$project->slug, $forSale->id]), route('site.unit', [$project->slug, $reserved->id]))
            ->not->toContain(route('site.unit', [$project->slug, $sold->id]))
            ->not->toContain(route('site.unit', [$project->slug, $blocked->id]))
            ->not->toContain(route('site.project', $draft->slug))
            ->not->toContain(route('site.unit', [$draft->slug, $draftUnit->id]))
            ->not->toContain(route('site.privacy-policy'))
            ->and($locations)->each->toStartWith('http');
    });

    it('lists the privacy policy once a version is published', function () {
        PrivacyPolicy::factory()->published()->create();

        expect((string) $this->get(route('sitemap'))->getContent())->toContain('<loc>'.route('site.privacy-policy').'</loc>');
    });

    it('dates each entry by its last change, in UTC', function () {
        $project = catalogProject();
        $unit = catalogUnit($project, 50);
        DB::table('projects')->where('id', $project->id)->update(['updated_at' => '2026-11-30 22:15:00']);
        DB::table('units')->where('id', $unit->id)->update(['updated_at' => '2026-12-01 03:00:00']);

        expect((string) $this->get(route('sitemap'))->getContent())
            ->toContain('<loc>'.route('site.project', $project->slug).'</loc>'."\n        <lastmod>2026-11-30T22:15:00+00:00</lastmod>")
            ->toContain('<loc>'.route('site.unit', [$project->slug, $unit->id]).'</loc>'."\n        <lastmod>2026-12-01T03:00:00+00:00</lastmod>");
    });

    it('builds every address from APP_URL, whatever the host of the request', function () {
        $project = catalogProject();
        $root = rtrim(config()->string('app.url'), '/');

        $sitemap = (string) $this->get('http://alias.example.com/sitemap.xml')->assertOk()->getContent();
        $robots = (string) $this->get('http://alias.example.com/robots.txt')->assertOk()->getContent();

        expect($sitemap)->toContain('<loc>'.$root.'/proyectos/'.$project->slug.'</loc>')->not->toContain('alias.example.com')
            ->and($robots)->toContain('Sitemap: '.$root.'/sitemap.xml')->not->toContain('alias.example.com');
    });

    it('runs the same number of queries for a small catalog as for a large one', function () {
        $queriesFor = function (int $size): int {
            foreach (range(1, $size) as $number) {
                $project = catalogProject();
                catalogUnit($project, 50 + $number);
                catalogUnit($project, 70 + $number);
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('sitemap'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        expect($queriesFor(1))->toBe($queriesFor(5));
    });

    it('is cacheable and sets no cookie', function () {
        $this->get(route('sitemap'))
            ->assertHeader('Cache-Control', 'max-age=3600, public')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Set-Cookie');
    });
});

it('serves robots.txt with the panel closed and the absolute sitemap', function () {
    $response = $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Set-Cookie');

    expect($response->getContent())->toBe("User-agent: *\nDisallow: /panel\n\nSitemap: ".route('sitemap')."\n")
        ->and(file_exists(public_path('robots.txt')))->toBeFalse();
});
