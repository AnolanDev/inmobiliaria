<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectMedia;
use Illuminate\Support\Facades\DB;

/**
 * Moves a photo to a position in the gallery (0 = first) and renumbers the
 * rest, as wire:sort reports a drag.
 */
class MoveProjectPhoto
{
    public function handle(ProjectMedia $photo, int $position): void
    {
        DB::transaction(function () use ($photo, $position): void {
            $project = Project::query()->whereKey($photo->project_id)->lockForUpdate()->firstOrFail();

            $ids = $project->photos()->pluck('id')->reject(fn (int $id): bool => $id === $photo->id)->values()->all();
            array_splice($ids, max(0, min($position, count($ids))), 0, [$photo->id]);

            foreach ($ids as $order => $id) {
                ProjectMedia::query()->whereKey($id)->update(['sort_order' => $order]);
            }
        });
    }
}
