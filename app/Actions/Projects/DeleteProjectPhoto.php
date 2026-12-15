<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectMedia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Removes a photo and its files. If it was the cover, the next photo in
 * gallery order takes over. A published project keeps at least one photo:
 * publication requires a cover (a rule of the application only).
 */
class DeleteProjectPhoto
{
    /**
     * @throws ValidationException when it is the last photo of a published project
     */
    public function handle(ProjectMedia $photo): void
    {
        DB::transaction(function () use ($photo): void {
            $project = Project::query()->whereKey($photo->project_id)->lockForUpdate()->firstOrFail();

            if ($project->isPublished() && $project->photos()->count() <= 1) {
                throw ValidationException::withMessages([
                    'photo' => __('A published project needs at least one photo. Unpublish it before deleting its last photo.'),
                ]);
            }

            // Read again under the lock: it may have become the cover since it was loaded.
            $locked = ProjectMedia::query()->whereKey($photo->id)->lockForUpdate()->firstOrFail();
            $locked->delete();

            if ($locked->is_cover) {
                $project->photos()->first()?->forceFill(['is_cover' => true])->save();
            }
        });

        Storage::disk(config()->string('media.disk'))->delete([$photo->path_web, $photo->path_thumb]);
    }
}
