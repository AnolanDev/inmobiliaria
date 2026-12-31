<?php

namespace App\Actions\Advisors;

use App\Models\Advisor;
use App\Support\InvalidPhoto;
use App\Support\PhotoProcessor;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The advisor's portrait: vertical (4:5) and cropped from the top, in WebP, without EXIF/GPS
 * metadata, under a random name. Replaces the previous one.
 */
class SetAdvisorPhoto
{
    public function __construct(
        private PhotoProcessor $photoProcessor,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @throws ValidationException on "photo"
     */
    public function handle(Advisor $advisor, UploadedFile $file): void
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.photos.max_kilobytes'));

        Validator::make(['photo' => $file], ['photo' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'photo.max' => __('The photo weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        ])->validate();

        try {
            $portrait = $this->photoProcessor->processPortrait(
                (string) $file->getRealPath(),
                config()->integer('media.advisors.photo_width'),
                config()->integer('media.advisors.photo_height'),
            );
        } catch (InvalidPhoto $exception) {
            throw ValidationException::withMessages(['photo' => $exception->getMessage()]);
        }

        $disk = Storage::disk(config()->string('media.disk'));
        $path = 'advisors/'.$advisor->id.'/'.Str::random(40).'.webp';
        $previousPhoto = $advisor->photo_path;

        $disk->put($path, $portrait['bytes']);
        $advisor->forceFill(['photo_path' => $path])->save();

        if ($previousPhoto !== null) {
            $disk->delete($previousPhoto);
        }
    }
}
