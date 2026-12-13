<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Marks a project as featured on the home page cover, or removes the mark.
 * At most Project::MAX_FEATURED: the mark is a slot from 1 to 5, unique and
 * checked by the database, so it never holds a sixth. The slot orders
 * nothing (the cover follows the manual order). A draft can be featured:
 * it takes a slot but never shows on the site. updated_at stays (it is the
 * sitemap's lastmod, and the project page did not change).
 */
class SetProjectFeatured
{
    /**
     * @throws ValidationException 'featured': no slot is free, or another administrator took it meanwhile
     */
    public function handle(Project $project, bool $featured): void
    {
        if (! $featured) {
            Project::query()->whereKey($project->id)->toBase()->update(['featured_slot' => null]);

            return;
        }

        if (Project::query()->whereKey($project->id)->value('featured_slot') !== null) {
            return;
        }

        $taken = array_map('intval', Project::query()->whereNotNull('featured_slot')->pluck('featured_slot')->all());
        $free = array_values(array_diff(range(1, Project::MAX_FEATURED), $taken))[0] ?? null;

        if ($free === null) {
            throw ValidationException::withMessages([
                'featured' => __('There are already :max featured projects: remove one before featuring another.', ['max' => Project::MAX_FEATURED]),
            ]);
        }

        try {
            Project::query()->whereKey($project->id)->whereNull('featured_slot')->toBase()->update(['featured_slot' => $free]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'featured' => __('Another administrator just changed the featured projects. Please try again.'),
            ]);
        }
    }
}
