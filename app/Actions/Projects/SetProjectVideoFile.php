<?php

namespace App\Actions\Projects;

use App\Enums\VideoSource;
use App\Models\Project;
use App\Support\FileType;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Uses an uploaded .mp4 as the project's video (the alternative to a
 * link). The content must really be MP4, whatever the file is called; the
 * size is capped by config/media.php and by what PHP accepts.
 */
class SetProjectVideoFile
{
    public function __construct(private UploadLimit $uploadLimit) {}

    /**
     * @throws ValidationException on "video_file"
     */
    public function handle(Project $project, UploadedFile $file): void
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.video.max_kilobytes'));

        Validator::make(['video_file' => $file], ['video_file' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'video_file.max' => __('The video weighs more than :max. Compress it (for example with HandBrake, "Fast 720p30") or use a YouTube or Vimeo link.', [
                'max' => UploadLimit::label($maxKilobytes),
            ]),
        ])->validate();

        if (strtolower($file->getClientOriginalExtension()) !== 'mp4' || FileType::detect((string) $file->getRealPath()) !== 'video/mp4') {
            throw ValidationException::withMessages([
                'video_file' => __('Only .mp4 videos are accepted.'),
            ]);
        }

        $disk = Storage::disk(config()->string('media.disk'));
        $path = 'projects/'.$project->id.'/video/'.Str::random(40).'.mp4';
        $previousFile = $project->video_path;

        $disk->putFileAs(dirname($path), $file, basename($path));

        $project->forceFill([
            'video_source' => VideoSource::Upload,
            'video_provider' => null,
            'video_external_id' => null,
            'video_path' => $path,
        ])->save();

        if ($previousFile !== null) {
            $disk->delete($previousFile);
        }
    }
}
