<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishProject
{
    /**
     * Checked under a lock on the project, the same one photo deletion takes:
     * the last photo cannot disappear while the project is being published.
     *
     * @throws ValidationException when location, zone, financing or the cover photo is missing
     */
    public function handle(Project $project): void
    {
        DB::transaction(function () use ($project): void {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $missing = $locked->missingForPublication();

            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'project' => __('To publish, complete: :fields.', ['fields' => implode(', ', $missing)]),
                ]);
            }

            if (! $locked->isPublished()) {
                $project->forceFill(['published_at' => now()])->save();
            }
        });
    }
}
