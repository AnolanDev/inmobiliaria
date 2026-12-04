<?php

namespace App\Actions\Projects;

use App\Models\Project;

/**
 * Takes a project off the public site. Projects are never deleted.
 */
class UnpublishProject
{
    public function handle(Project $project): void
    {
        $project->forceFill(['published_at' => null])->save();
    }
}
