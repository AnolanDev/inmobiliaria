<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a project's brochure and its file.
 */
class RemoveProjectBrochure
{
    public function handle(Project $project): void
    {
        $previous = DB::transaction(function () use ($project): ?string {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            $previous = $locked->brochure_path;

            $locked->forceFill(['brochure_path' => null, 'brochure_kilobytes' => null])->save();

            return $previous;
        });

        if ($previous !== null) {
            Storage::disk(config()->string('media.brochure.disk'))->delete($previous);
        }

        $project->refresh();
    }
}
