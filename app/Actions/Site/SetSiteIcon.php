<?php

namespace App\Actions\Site;

use App\Models\SiteSetting;
use App\Models\User;
use App\Support\InvalidPhoto;
use App\Support\SiteIcons;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The site's own icon: a square PNG or WebP that becomes the favicons
 * instead of the logo (a wide logo makes a tiny favicon).
 */
class SetSiteIcon
{
    public function __construct(
        private SiteIcons $siteIcons,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @throws ValidationException on "icon"
     */
    public function handle(User $by, UploadedFile $file): void
    {
        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.logo.max_kilobytes'));

        Validator::make(['icon' => $file], ['icon' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'icon.max' => __('The image weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        ])->validate();

        try {
            $token = $this->siteIcons->store((string) $file->getRealPath());
        } catch (InvalidPhoto $exception) {
            throw ValidationException::withMessages(['icon' => $exception->getMessage()]);
        }

        try {
            $previousToken = DB::transaction(function () use ($by, $token): ?string {
                $settings = SiteSetting::query()->lockForUpdate()->findOrFail(SiteSetting::ID);
                $previous = $settings->icon_token;

                $settings->forceFill(['icon_token' => $token, 'icon_is_custom' => true, 'updated_by' => $by->id])->save();

                return $previous;
            });
        } catch (\Throwable $exception) {
            // Nothing points at the new icons: they go.
            $this->siteIcons->delete($token);

            throw $exception;
        }

        $this->siteIcons->delete($previousToken);
        SiteSetting::forgetCurrent();
    }
}
