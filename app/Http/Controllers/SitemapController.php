<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Advisor;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\Unit;
use App\Support\PublicUrl;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Response;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Carbon;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * sitemap.xml and robots.txt for search engines. The absolute addresses
 * hang from APP_URL (PublicUrl), never from the host of the request, so no
 * domain lives in the repository and an alias never leaks into them. The sitemap
 * lists what the public site shows: home, catalog, the advisors page while
 * an advisor is public, the contact page while it has something to show,
 * the privacy policy once published, published projects and their units
 * for sale or reserved, never drafts nor sold or blocked units. A fixed
 * number of queries.
 */
class SitemapController extends Controller
{
    /**
     * The middleware of the web group these responses go without: they need
     * no session, no user and set no cookie.
     *
     * @var list<class-string>
     */
    public const STATELESS = [
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        EnsureUserIsActive::class,
    ];

    public function sitemap(): Response
    {
        $projects = Project::forPublicSite()->orderBy('projects.id')->get();

        // Available in units.status covers "for sale" and "reserved": a reservation never changes it.
        $units = Unit::forPublicSite()
            ->whereIn('units.project_id', $projects->modelKeys())
            ->where('units.status', 'available')
            ->orderBy('units.id')
            ->get()
            ->groupBy('project_id');

        $policy = PrivacyPolicy::current();

        /** @var list<array{loc: string, lastmod: Carbon|null}> $entries */
        $entries = [
            ['loc' => PublicUrl::of(route('home')), 'lastmod' => null],
            ['loc' => PublicUrl::of(route('projects.catalog')), 'lastmod' => null],
        ];

        // Without public advisors, the advisors page is a notice that is not indexed.
        if (Advisor::anyPublic()) {
            $entries[] = ['loc' => PublicUrl::of(route('site.advisors')), 'lastmod' => null];
        }

        // Without any channel nor visit form, the contact page is a notice that is not indexed.
        if (SitePageController::contactPage()['hasContent']) {
            $entries[] = ['loc' => PublicUrl::of(route('site.contact')), 'lastmod' => null];
        }

        if ($policy !== null) {
            $entries[] = ['loc' => PublicUrl::of(route('site.privacy-policy')), 'lastmod' => $policy->published_at];
        }

        foreach ($projects as $project) {
            $entries[] = ['loc' => PublicUrl::of(route('site.project', $project->slug)), 'lastmod' => $project->updated_at];

            foreach ($units->get($project->id, collect()) as $unit) {
                $entries[] = ['loc' => PublicUrl::of(route('site.unit', [$project->slug, $unit->id])), 'lastmod' => $unit->updated_at];
            }
        }

        return response()
            ->view('sitemap', ['entries' => $entries])
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * The staging subdomain closes everything and announces no sitemap: its
     * addresses must never reach a search engine.
     */
    public function robots(): Response
    {
        $lines = app()->environment('staging')
            ? ['User-agent: *', 'Disallow: /']
            : ['User-agent: *', 'Disallow: /panel', '', 'Sitemap: '.PublicUrl::of(route('sitemap'))];

        return response(implode("\n", $lines)."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
