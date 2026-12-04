<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Validation\ValidationException;

class PublishProject
{
    /**
     * @throws ValidationException when location, zone or financing is missing
     */
    public function handle(Project $project): void
    {
        $missing = $project->missingForPublication();

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'project' => __('To publish, complete: :fields.', ['fields' => implode(', ', $missing)]),
            ]);
        }

        if (! $project->isPublished()) {
            $project->forceFill(['published_at' => now()])->save();
        }
    }
}
