<?php

namespace App\Actions\Site;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes the logo for dark backgrounds: the footer goes back to the trade
 * name in white text.
 */
class RemoveSiteDarkLogo
{
    public function handle(User $by): void
    {
        $previous = DB::transaction(function () use ($by): ?string {
            $settings = SiteSetting::query()->lockForUpdate()->findOrFail(SiteSetting::ID);
            $previous = $settings->dark_logo_path;

            $settings->forceFill([
                'dark_logo_path' => null,
                'dark_logo_width' => null,
                'dark_logo_height' => null,
                'updated_by' => $by->id,
            ])->save();

            return $previous;
        });

        if ($previous !== null) {
            Storage::disk(config()->string('media.disk'))->delete($previous);
        }

        SiteSetting::forgetCurrent();
    }
}
