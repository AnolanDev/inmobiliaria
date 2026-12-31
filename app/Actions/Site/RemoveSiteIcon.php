<?php

namespace App\Actions\Site;

use App\Models\SiteSetting;
use App\Models\User;
use App\Support\InvalidPhoto;
use App\Support\SiteIcons;
use Illuminate\Support\Facades\DB;

/**
 * Removes the uploaded icon: the favicons are made again from the logo, or
 * the neutral ones come back when there is no logo.
 */
class RemoveSiteIcon
{
    public function __construct(private SiteIcons $siteIcons) {}

    public function handle(User $by): void
    {
        $current = SiteSetting::query()->findOrFail(SiteSetting::ID);

        if (! $current->icon_is_custom) {
            return;
        }

        try {
            $fromLogo = $current->logo_path === null ? null : $this->siteIcons->storeFromLogo($current->logo_path);
        } catch (InvalidPhoto) {
            $fromLogo = null;
        }

        try {
            $previousToken = DB::transaction(function () use ($by, $fromLogo): ?string {
                $settings = SiteSetting::query()->lockForUpdate()->findOrFail(SiteSetting::ID);
                $previous = $settings->icon_token;

                $settings->forceFill(['icon_token' => $fromLogo, 'icon_is_custom' => false, 'updated_by' => $by->id])->save();

                return $previous;
            });
        } catch (\Throwable $exception) {
            // Nothing points at the icons just made from the logo: they go.
            $this->siteIcons->delete($fromLogo);

            throw $exception;
        }

        $this->siteIcons->delete($previousToken);
        SiteSetting::forgetCurrent();
    }
}
