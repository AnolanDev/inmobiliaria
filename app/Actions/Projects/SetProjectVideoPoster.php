<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Support\InvalidPhoto;
use App\Support\PhotoProcessor;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The image shown before the video plays. Processed like gallery photos
 * (WebP, no metadata). Without one, the cover photo is used.
 */
class SetProjectVideoPoster
{
    public function __construct(
        private PhotoProcessor $photoProcessor,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @throws ValidationException on "poster"
     */
    public function handle(Project $project, UploadedFile $file): void
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.photos.max_kilobytes'));

        Validator::make(['poster' => $file], ['poster' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'poster.max' => __('The photo weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        ])->validate();

        try {
            [$web] = $this->photoProcessor->process((string) $file->getRealPath(), [config()->integer('media.photos.web_width')]);
        } catch (InvalidPhoto $exception) {
            throw ValidationException::withMessages(['poster' => $exception->getMessage()]);
        }

        $disk = Storage::disk(config()->string('media.disk'));
        $path = 'projects/'.$project->id.'/video/'.Str::random(40).'-poster.webp';
        $previousPoster = $project->video_poster_path;

        $disk->put($path, $web['bytes']);
        $project->forceFill(['video_poster_path' => $path])->save();

        if ($previousPoster !== null) {
            $disk->delete($previousPoster);
        }
    }
}
