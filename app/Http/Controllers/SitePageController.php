<?php

namespace App\Http\Controllers;

use App\Enums\PublicUnitStatus;
use App\Enums\UnitType;
use App\Models\Advisor;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\Unit;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The public project and unit pages, and the privacy policy. No session
 * needed: only published projects, read with their public columns, and
 * only a published policy; anything else is a 404. A project's brochure is
 * only ever downloaded, never shown in the browser.
 */
class SitePageController extends Controller
{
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
        $project->load(['municipality.department', 'cover']);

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
     * The privacy policy in force; a 404 while none is published.
     */
    public function privacyPolicy(): View
    {
        $policy = PrivacyPolicy::current();

        abort_if($policy === null, 404);

        return view('pages.site.privacy-policy', ['policy' => $policy]);
    }

    private function publishedProject(string $slug): Project
    {
        return Project::forPublicSite()->where('projects.slug', $slug)->firstOrFail();
    }
}
