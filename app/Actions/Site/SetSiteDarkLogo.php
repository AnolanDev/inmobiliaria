<?php

namespace App\Actions\Site;

use App\Models\SiteSetting;
use App\Models\User;
use App\Support\InvalidPhoto;
use App\Support\PhotoProcessor;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The logo for dark backgrounds (the footer): PNG or WebP (never SVG),
 * processed like the logo, a WebP with its transparency under a random
 * name. It makes no favicons. Replaces the previous one.
 */
class SetSiteDarkLogo
{
    public function __construct(
        private PhotoProcessor $photoProcessor,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @throws ValidationException on "dark_logo"
     */
    public function handle(User $by, UploadedFile $file): void
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.logo.max_kilobytes'));

        Validator::make(['dark_logo' => $file], ['dark_logo' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'dark_logo.max' => __('The image weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        ])->validate();

        try {
            $logo = $this->photoProcessor->processLogo((string) $file->getRealPath(), config()->integer('media.logo.max_width'));
        } catch (InvalidPhoto $exception) {
            throw ValidationException::withMessages(['dark_logo' => $exception->getMessage()]);
        }

        $disk = Storage::disk(config()->string('media.disk'));
        $path = 'site/logo-dark-'.Str::random(40).'.webp';

        try {
            $disk->put($path, $logo['bytes']);

            $previous = DB::transaction(function () use ($by, $path, $logo): ?string {
                $settings = SiteSetting::query()->lockForUpdate()->findOrFail(SiteSetting::ID);
                $previous = $settings->dark_logo_path;

                $settings->forceFill([
                    'dark_logo_path' => $path,
                    'dark_logo_width' => $logo['width'],
                    'dark_logo_height' => $logo['height'],
                    'updated_by' => $by->id,
                ])->save();

                return $previous;
            });
        } catch (\Throwable $exception) {
            // Nothing points at the new file: it goes.
            $disk->delete($path);

            throw $exception;
        }

        if ($previous !== null) {
            $disk->delete($previous);
        }

        SiteSetting::forgetCurrent();
    }
}
