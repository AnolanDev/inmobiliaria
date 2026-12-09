<?php

namespace App\Http\Controllers;

use App\Enums\PublicUnitStatus;
use App\Models\Advisor;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Contracts\View\View;

/**
 * The public project and unit pages, and the privacy policy. No session
 * needed: only published projects, read with their public columns, and
 * only a published policy; anything else is a 404.
 */
class SitePageController extends Controller
{
    public function project(string $slug): View
    {
        $project = $this->publishedProject($slug);
        $project->load(['municipality.department', 'photos', 'amenities']);
        $project->setRelation('cover', $project->photos->firstWhere('is_cover', true));

        /** @var object{available: int|string, lowest: int|string|null} $forSale */
        $forSale = $project->units()->forSale()->toBase()
            ->selectRaw('COUNT(*) AS available, MIN(units.price) AS lowest')
            ->first();

        return view('pages.site.project', [
            'project' => $project,
            'advisors' => Advisor::forPublicSite($project)->get(),
            'availableUnits' => (int) $forSale->available,
            'lowestPrice' => $forSale->lowest === null ? null : (int) $forSale->lowest,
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
