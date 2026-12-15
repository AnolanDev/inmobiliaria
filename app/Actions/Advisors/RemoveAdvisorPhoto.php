<?php

namespace App\Actions\Advisors;

use App\Models\Advisor;
use Illuminate\Support\Facades\Storage;

class RemoveAdvisorPhoto
{
    public function handle(Advisor $advisor): void
    {
        $photo = $advisor->photo_path;

        if ($photo === null) {
            return;
        }

        $advisor->forceFill(['photo_path' => null])->save();

        Storage::disk(config()->string('media.disk'))->delete($photo);
    }
}
