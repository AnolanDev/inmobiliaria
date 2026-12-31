<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Support\FileType;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A project's brochure: a PDF, checked by its content whatever the file is
 * called, kept on the private brochure disk under a random name. The site
 * serves it only as a download, through a route. Replaces the previous one.
 */
class SetProjectBrochure
{
    public function __construct(private UploadLimit $uploadLimit) {}

    /**
     * @throws ValidationException on "brochure"
     */
    public function handle(Project $project, UploadedFile $file): void
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.brochure.max_kilobytes'));

        Validator::make(['brochure' => $file], ['brochure' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'brochure.max' => __('The brochure weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        ])->validate();

        $source = (string) $file->getRealPath();
        $handle = fopen($source, 'rb');
        $header = $handle === false ? '' : (string) fread($handle, 5);

        if ($handle !== false) {
            fclose($handle);
        }

        if ($header !== '%PDF-' || FileType::detect($source) !== 'application/pdf') {
            throw ValidationException::withMessages(['brochure' => __('Only PDF files are accepted.')]);
        }

        $disk = Storage::disk(config()->string('media.brochure.disk'));
        $path = 'brochures/'.$project->id.'/'.Str::random(40).'.pdf';

        try {
            $disk->putFileAs(dirname($path), $file, basename($path));

            $previous = DB::transaction(function () use ($project, $path, $file): ?string {
                $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
                $previous = $locked->brochure_path;

                $locked->forceFill([
                    'brochure_path' => $path,
                    'brochure_kilobytes' => max(1, (int) ceil((int) $file->getSize() / 1024)),
                ])->save();

                return $previous;
            });
        } catch (Throwable $exception) {
            // Nothing points at the new file: it goes.
            $disk->delete($path);

            throw $exception;
        }

        if ($previous !== null) {
            $disk->delete($previous);
        }

        $project->refresh();
    }
}
