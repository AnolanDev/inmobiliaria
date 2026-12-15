<?php

namespace App\Http\Controllers;

use App\Enums\PublicUnitStatus;
use App\Enums\UnitType;
use App\Models\Advisor;
use App\Models\Municipality;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\Unit;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The public home, project, unit, advisors and contact pages, and the privacy policy. No
 * session needed: only published projects, read with their public columns,
 * and only a published policy; anything else is a 404. A project's
 * brochure is only ever downloaded, never shown in the browser. The
 * previous website's project addresses redirect by legacy id.
 */
class SitePageController extends Controller
{
    /** How many project cards the home page shows (then "See all projects"). */
    public const HOME_PROJECTS = 6;

    /**
     * The home page: the cover that rotates among the featured projects (or
     * shows the first one of the manual order) with the search over the
     * catalog, the first projects of the manual order and the "Walk the
     * land" block with the visit form. Without published projects, only the
     * title: no cover and nothing to search.
     */
    public function home(): View
    {
        $coverProjects = Project::homeCovers();

        return view('pages.site.home', [
            'coverProjects' => $coverProjects,
            'projects' => Project::forPublicSite()
                ->withCardData()
                ->inSiteOrder()
                ->limit(self::HOME_PROJECTS)
                ->get(),
            'locations' => $coverProjects->isEmpty() ? [] : $this->searchLocations(),
        ]);
    }

    public function project(string $slug): View
    {
        $project = $this->publishedProject($slug);
        $project->load(['municipality.department', 'photos', 'amenities', 'services', 'travelTimes', 'priceInclusions']);
        $project->setRelation('cover', $project->photos->firstWhere('is_cover', true));

        /** @var object{available: int|string, lowest: int|string|null, smallest: string|null, largest: string|null, not_lots: int|string|null} $forSale */
        $forSale = $project->units()->forSale()->toBase()
            ->selectRaw('COUNT(*) AS available, MIN(units.price) AS lowest, MIN(units.area_m2) AS smallest, MAX(units.area_m2) AS largest')
            ->selectRaw('SUM(units.type <> ?) AS not_lots', [UnitType::Lot->value])
            ->first();

        return view('pages.site.project', [
            'project' => $project,
            'advisors' => Advisor::forPublicSite($project)->get(),
            'availableUnits' => (int) $forSale->available,
            'lowestPrice' => $forSale->lowest === null ? null : (int) $forSale->lowest,
            'lotSizes' => Format::lotSizes($forSale->smallest, $forSale->largest, (int) $forSale->not_lots === 0),
        ]);
    }

    /**
     * The previous website's page of a project (/proyectos/{id}): a 301 to
     * its page while it is published; a 302 to the catalog while it exists
     * unpublished (an imported draft under review), so search engines do
     * not keep a destination yet; a 404 when no project came from there.
     * A draft is only checked for existence, never read.
     */
    public function legacyProject(string $legacyId): RedirectResponse
    {
        $slug = Project::forPublicSite()->where('projects.legacy_id', $legacyId)->value('slug');

        if ($slug !== null) {
            return redirect()->route('site.project', $slug, 301);
        }

        abort_unless(Project::query()->where('legacy_id', $legacyId)->exists(), 404);

        return redirect()->route('projects.catalog', status: 302);
    }

    /**
     * The brochure of a published project, as a download: attachment and
     * nosniff, so the PDF never opens in the site's origin. Read apart from
     * the public columns (brochure_path is never one).
     */
    public function brochure(string $slug): StreamedResponse
    {
        $project = $this->publishedProject($slug);
        $path = Project::query()->whereKey($project->id)->value('brochure_path');
        $disk = Storage::disk(config()->string('media.brochure.disk'));

        abort_if(! is_string($path) || ! $disk->exists($path), 404);

        return $disk->download($path, 'brochure-'.$project->slug.'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function unit(string $slug, int $unit): View
    {
        $project = $this->publishedProject($slug);
        $project->load(['municipality.department', 'cover', 'priceInclusions']);

        $unit = Unit::forPublicSite()->where('units.project_id', $project->id)->whereKey($unit)->firstOrFail();
        $status = $unit->publicStatus();

        return view('pages.site.unit', [
            'project' => $project,
            'unit' => $unit,
            'status' => $status,
            'plan' => $status === PublicUnitStatus::Available ? $project->installmentPlanFor($unit->price) : null,
            'advisors' => Advisor::forPublicSite($project)->get(),
        ]);
    }

    /**
     * "Nuestro equipo": the public advisors (authorized, by the database's
     * CHECK), the featured ones first and then the rest, each group in the
     * manual order; each with the published projects they attend, in the
     * order of the site. Two queries for any number of advisors.
     */
    public function advisors(): View
    {
        $advisors = Advisor::forPublicSite()
            ->with(['projects' => fn ($projects) => $projects
                // Like Project::forPublicSite(): published ones, with their public columns only.
                ->select(array_map(fn (string $column): string => 'projects.'.$column, Project::PUBLIC_COLUMNS))
                ->published()
                ->inSiteOrder()])
            ->get();

        return view('pages.site.advisors', [
            'featured' => $advisors->filter(fn (Advisor $advisor): bool => $advisor->featured_slot !== null)->values(),
            'others' => $advisors->filter(fn (Advisor $advisor): bool => $advisor->featured_slot === null)->values(),
        ]);
    }

    /**
     * "Contáctenos": the company's public channels (general WhatsApp, phone,
     * email), its office address, opening hours and social networks, and
     * the visit form with the published projects to choose (only with a
     * published privacy policy). Without any of them, a short notice that
     * is not indexed. Never the internal email for notices.
     */
    public function contact(): View
    {
        return view('pages.site.contact', ['settings' => SiteSetting::current(), ...self::contactPage()]);
    }

    /**
     * What the contact page has: the visit form (a published privacy
     * policy and a published project to choose) and, with it or with any
     * public channel, something to show. The page and the sitemap ask the
     * same question here, so they never disagree.
     *
     * @return array{hasVisitForm: bool, hasContent: bool}
     */
    public static function contactPage(): array
    {
        $hasVisitForm = PrivacyPolicy::current() !== null && Project::forPublicSite()->exists();

        return [
            'hasVisitForm' => $hasVisitForm,
            'hasContent' => $hasVisitForm || SiteSetting::current()->hasPublicContact(),
        ];
    }

    /**
     * The privacy policy in force; a 404 while none is published.
     */
    public function privacyPolicy(): View
    {
        $policy = PrivacyPolicy::current();

        abort_if($policy === null, 404);

        return view('pages.site.privacy-policy', ['policy' => $policy]);
    }

    /**
     * The places of the home search: the departments with published
     * projects, each with its municipalities that have them, by name. One
     * query.
     *
     * @return list<array{id: int, name: string, municipalities: list<array{id: int, name: string}>}>
     */
    private function searchLocations(): array
    {
        $rows = Municipality::query()
            ->toBase()
            ->join('departments', 'departments.id', '=', 'municipalities.department_id')
            ->whereIn('municipalities.id', Project::forPublicSite()->select('projects.municipality_id'))
            ->orderBy('departments.name')
            ->orderBy('municipalities.name')
            ->get(['municipalities.id', 'municipalities.name', 'departments.id AS department_id', 'departments.name AS department_name']);

        $departments = [];

        foreach ($rows as $row) {
            /** @var object{id: int|string, name: string, department_id: int|string, department_name: string} $row */
            $departments[(int) $row->department_id] ??= ['id' => (int) $row->department_id, 'name' => $row->department_name, 'municipalities' => []];
            $departments[(int) $row->department_id]['municipalities'][] = ['id' => (int) $row->id, 'name' => $row->name];
        }

        return array_values($departments);
    }

    private function publishedProject(string $slug): Project
    {
        return Project::forPublicSite()->where('projects.slug', $slug)->firstOrFail();
    }
}
