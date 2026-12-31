<?php

namespace App\Actions\Projects;

use App\Enums\VideoSource;
use App\Models\Project;
use Illuminate\Support\Facades\Storage;

/**
 * Leaves the project without video, deleting the uploaded .mp4 and the
 * poster, if any.
 */
class RemoveProjectVideo
{
    public function handle(Project $project): void
    {
        $files = array_values(array_filter([$project->video_path, $project->video_poster_path]));

        $project->forceFill([
            'video_source' => VideoSource::None,
            'video_provider' => null,
            'video_external_id' => null,
            'video_path' => null,
            'video_poster_path' => null,
        ])->save();

        Storage::disk(config()->string('media.disk'))->delete($files);
    }
}
