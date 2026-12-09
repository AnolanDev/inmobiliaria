<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectMedia;
use Illuminate\Support\Facades\DB;

/**
 * Makes a photo the project's cover. The old cover is cleared first: the
 * unique index on the generated cover_project_id allows only one.
 */
class SetProjectCover
{
    public function handle(ProjectMedia $photo): void
    {
        DB::transaction(function () use ($photo): void {
            Project::query()->whereKey($photo->project_id)->lockForUpdate()->firstOrFail();

            ProjectMedia::query()
                ->where('project_id', $photo->project_id)
                ->where('is_cover', true)
                ->whereKeyNot($photo->id)
                ->update(['is_cover' => false]);

            $photo->forceFill(['is_cover' => true])->save();
        });
    }
}
