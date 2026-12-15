<?php

namespace App\Actions\Projects;

use App\Enums\VideoSource;
use App\Models\Project;
use App\Support\VideoLink;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Uses a YouTube or Vimeo video (the recommended option: it takes no space
 * on the server). Only provider + id are kept. A previously uploaded .mp4
 * is deleted; the poster stays.
 */
class SetProjectVideoLink
{
    /**
     * @throws ValidationException on "video_url" when it is not a YouTube or Vimeo video
     */
    public function handle(Project $project, string $url): void
    {
        $link = VideoLink::parse($url);

        if ($link === null) {
            throw ValidationException::withMessages([
                'video_url' => __('Paste the link of a YouTube or Vimeo video.'),
            ]);
        }

        $previousFile = $project->video_path;

        $project->forceFill([
            'video_source' => VideoSource::Link,
            'video_provider' => $link->provider,
            'video_external_id' => $link->id,
            'video_path' => null,
        ])->save();

        if ($previousFile !== null) {
            Storage::disk(config()->string('media.disk'))->delete($previousFile);
        }
    }
}
