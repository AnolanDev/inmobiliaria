<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the video's own poster: the cover photo is shown instead.
 */
class RemoveProjectVideoPoster
{
    public function handle(Project $project): void
    {
        $poster = $project->video_poster_path;

        if ($poster === null) {
            return;
        }

        $project->forceFill(['video_poster_path' => null])->save();

        Storage::disk(config()->string('media.disk'))->delete($poster);
    }
}
