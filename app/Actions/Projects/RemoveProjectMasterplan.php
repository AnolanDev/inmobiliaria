<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a project's masterplan and its files.
 */
class RemoveProjectMasterplan
{
    public function handle(Project $project): void
    {
        $previous = DB::transaction(function () use ($project): array {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            $previous = array_values(array_filter([$locked->masterplan_path, $locked->masterplan_thumb_path]));

            $locked->forceFill([
                'masterplan_path' => null,
                'masterplan_thumb_path' => null,
                'masterplan_width' => null,
                'masterplan_height' => null,
            ])->save();

            return $previous;
        });

        Storage::disk(config()->string('media.disk'))->delete($previous);
        $project->refresh();
    }
}
