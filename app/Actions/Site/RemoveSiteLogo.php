<?php

namespace App\Actions\Site;

use App\Models\SiteSetting;
use App\Models\User;
use App\Support\SiteIcons;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes the logo: the site goes back to the neutral one. The favicons
 * made from the logo go too; an uploaded icon stays.
 */
class RemoveSiteLogo
{
    public function __construct(private SiteIcons $siteIcons) {}

    public function handle(User $by): void
    {
        [$previousLogo, $removedToken] = DB::transaction(function () use ($by): array {
            $settings = SiteSetting::query()->lockForUpdate()->findOrFail(SiteSetting::ID);
            $previous = [$settings->logo_path, $settings->icon_is_custom ? null : $settings->icon_token];

            $settings->forceFill([
                'logo_path' => null,
                'logo_width' => null,
                'logo_height' => null,
                'icon_token' => $settings->icon_is_custom ? $settings->icon_token : null,
                'updated_by' => $by->id,
            ])->save();

            return $previous;
        });

        if ($previousLogo !== null) {
            Storage::disk(config()->string('media.disk'))->delete($previousLogo);
        }

        $this->siteIcons->delete($removedToken);
        SiteSetting::forgetCurrent();
    }
}
