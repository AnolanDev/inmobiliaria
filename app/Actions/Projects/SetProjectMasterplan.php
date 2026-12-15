<?php

namespace App\Actions\Projects;

use App\Models\Project;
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
 * A project's masterplan: an image processed like the photos (type by
 * content, megapixels before decoding, WebP without metadata), kept larger
 * so its details read when enlarged, plus a thumbnail. Replaces the
 * previous one.
 */
class SetProjectMasterplan
{
    public function __construct(
        private PhotoProcessor $photoProcessor,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @throws ValidationException on "masterplan"
     */
    public function handle(Project $project, UploadedFile $file): void
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.photos.max_kilobytes'));

        Validator::make(['masterplan' => $file], ['masterplan' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'masterplan.max' => __('The image weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        ])->validate();

        try {
            [$web, $thumb] = $this->photoProcessor->process((string) $file->getRealPath(), [
                config()->integer('media.masterplan.web_width'),
                config()->integer('media.masterplan.thumb_width'),
            ]);
        } catch (InvalidPhoto $exception) {
            throw ValidationException::withMessages(['masterplan' => $exception->getMessage()]);
        }

        $disk = Storage::disk(config()->string('media.disk'));
        $name = 'projects/'.$project->id.'/masterplan/'.Str::random(40);
        $paths = ['web' => $name.'-web.webp', 'thumb' => $name.'-thumb.webp'];

        try {
            $disk->put($paths['web'], $web['bytes']);
            $disk->put($paths['thumb'], $thumb['bytes']);

            $previous = DB::transaction(function () use ($project, $paths, $web): array {
                $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
                $previous = array_values(array_filter([$locked->masterplan_path, $locked->masterplan_thumb_path]));

                $locked->forceFill([
                    'masterplan_path' => $paths['web'],
                    'masterplan_thumb_path' => $paths['thumb'],
                    'masterplan_width' => $web['width'],
                    'masterplan_height' => $web['height'],
                ])->save();

                return $previous;
            });
        } catch (Throwable $exception) {
            // Nothing points at the new files: they go.
            $disk->delete(array_values($paths));

            throw $exception;
        }

        $disk->delete($previous);
        $project->refresh();
    }
}
