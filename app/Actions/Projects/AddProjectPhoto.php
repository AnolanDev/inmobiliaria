<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectMedia;
use App\Support\InvalidPhoto;
use App\Support\PhotoProcessor;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Adds one photo to a project's gallery: a web version and a thumbnail,
 * WebP without metadata. One photo per call, so a failing photo never takes
 * the rest of a batch with it. The first photo becomes the cover.
 */
class AddProjectPhoto
{
    public function __construct(
        private PhotoProcessor $photoProcessor,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @throws ValidationException on the "photo" key, with a message for the uploader
     */
    public function handle(Project $project, UploadedFile $file): ProjectMedia
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.photos.max_kilobytes'));

        Validator::make(['photo' => $file], ['photo' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'photo.max' => __('The photo weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        ])->validate();

        // Checked again under lock below; this one saves processing a photo
        // that cannot be added.
        $this->ensureRoomFor($project);

        try {
            [$web, $thumb] = $this->photoProcessor->process((string) $file->getRealPath(), [
                config()->integer('media.photos.web_width'),
                config()->integer('media.photos.thumb_width'),
            ]);
        } catch (InvalidPhoto $exception) {
            throw ValidationException::withMessages(['photo' => $exception->getMessage()]);
        }

        $disk = Storage::disk(config()->string('media.disk'));
        $name = 'projects/'.$project->id.'/photos/'.Str::random(40);
        $paths = ['web' => $name.'-web.webp', 'thumb' => $name.'-thumb.webp'];

        $disk->put($paths['web'], $web['bytes']);
        $disk->put($paths['thumb'], $thumb['bytes']);

        try {
            return DB::transaction(function () use ($project, $paths, $web): ProjectMedia {
                Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
                $this->ensureRoomFor($project);

                $photo = new ProjectMedia;
                $photo->forceFill([
                    'project_id' => $project->id,
                    'path_web' => $paths['web'],
                    'path_thumb' => $paths['thumb'],
                    'width' => $web['width'],
                    'height' => $web['height'],
                    'alt' => $project->name,
                    'sort_order' => (int) $project->photos()->max('sort_order') + 1,
                    'is_cover' => ! $project->cover()->exists(),
                ])->save();

                return $photo;
            });
        } catch (Throwable $exception) {
            $disk->delete(array_values($paths));

            throw $exception;
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureRoomFor(Project $project): void
    {
        $max = config()->integer('media.photos.max_per_project');

        if ($project->photos()->count() >= $max) {
            throw ValidationException::withMessages([
                'photo' => __('The project already has :max photos, the maximum.', ['max' => $max]),
            ]);
        }
    }
}
