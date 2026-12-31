<?php

namespace App\Actions\Site;

use App\Models\SiteSetting;
use App\Models\User;
use App\Support\InvalidPhoto;
use App\Support\PhotoProcessor;
use App\Support\SiteIcons;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The site's logo: PNG or WebP (never SVG), kept as a WebP with its
 * transparency under a random name. Without an uploaded icon, the favicons
 * are made again from it. Replaces the previous logo.
 */
class SetSiteLogo
{
    public function __construct(
        private PhotoProcessor $photoProcessor,
        private SiteIcons $siteIcons,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @throws ValidationException on "logo"
     */
    public function handle(User $by, UploadedFile $file): void
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.logo.max_kilobytes'));

        Validator::make(['logo' => $file], ['logo' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'logo.max' => __('The image weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        ])->validate();

        $source = (string) $file->getRealPath();
        $current = SiteSetting::query()->findOrFail(SiteSetting::ID);

        try {
            $logo = $this->photoProcessor->processLogo($source, config()->integer('media.logo.max_width'));
            $newToken = $current->icon_is_custom ? null : $this->siteIcons->store($source);
        } catch (InvalidPhoto $exception) {
            throw ValidationException::withMessages(['logo' => $exception->getMessage()]);
        }

        $disk = Storage::disk(config()->string('media.disk'));
        $path = 'site/logo-'.Str::random(40).'.webp';

        try {
            $disk->put($path, $logo['bytes']);

            [$previousLogo, $replacedToken] = $this->save($by, $path, $logo, $newToken);
        } catch (\Throwable $exception) {
            // Nothing points at the new files: they go.
            $disk->delete($path);
            $this->siteIcons->delete($newToken);

            throw $exception;
        }

        if ($previousLogo !== null) {
            $disk->delete($previousLogo);
        }

        $this->siteIcons->delete($replacedToken);
        SiteSetting::forgetCurrent();
    }

    /**
     * @param  array{bytes: string, width: int, height: int}  $logo
     * @return array{0: string|null, 1: string|null} the previous logo and the icon token to delete
     */
    private function save(User $by, string $path, array $logo, ?string $newToken): array
    {
        return DB::transaction(function () use ($by, $path, $logo, $newToken): array {
            $settings = SiteSetting::query()->lockForUpdate()->findOrFail(SiteSetting::ID);
            $previous = [$settings->logo_path, null];

            $settings->forceFill([
                'logo_path' => $path,
                'logo_width' => $logo['width'],
                'logo_height' => $logo['height'],
                'updated_by' => $by->id,
            ]);

            if ($newToken !== null) {
                // An icon uploaded meanwhile wins: the icons just made from the logo go.
                $previous[1] = $settings->icon_is_custom ? $newToken : $settings->icon_token;
                $settings->icon_token = $settings->icon_is_custom ? $settings->icon_token : $newToken;
            }

            $settings->save();

            return $previous;
        });
    }
}
