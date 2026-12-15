<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Moves a project in the manual order of the public site ("Orden en el
 * sitio") and renumbers the rest: to a position (0 = first), as wire:sort
 * reports a drag, or some places up or down, as the "Subir" and "Bajar"
 * buttons ask. Drafts have their place too. updated_at stays: the order is
 * no change of the project (and updated_at is the sitemap's lastmod).
 */
class MoveProject
{
    public function handle(Project $project, int $position): void
    {
        $this->reorder($project, fn (int $current): int => $position);
    }

    /**
     * Negative places go up. Counted on the locked list, so a move by
     * another administrator in between is taken into account.
     */
    public function step(Project $project, int $places): void
    {
        $this->reorder($project, fn (int $current): int => $current + $places);
    }

    /**
     * @param  Closure(int): int  $target  the new position, from the current one
     */
    private function reorder(Project $project, Closure $target): void
    {
        DB::transaction(function () use ($project, $target): void {
            // The whole list is small: locking it keeps two moves from mixing.
            $ids = array_values(array_map('intval', Project::query()->inSiteOrder()->lockForUpdate()->pluck('id')->all()));
            $current = array_search($project->id, $ids, true);

            if ($current === false) {
                return;
            }

            array_splice($ids, $current, 1);
            array_splice($ids, max(0, min($target($current), count($ids))), 0, [$project->id]);

            foreach ($ids as $index => $id) {
                Project::query()->whereKey($id)->where('sort_order', '!=', $index + 1)->toBase()->update(['sort_order' => $index + 1]);
            }
        });
    }
}
