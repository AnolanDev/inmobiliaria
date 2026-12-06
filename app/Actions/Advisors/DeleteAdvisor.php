<?php

namespace App\Actions\Advisors;

use App\Models\Advisor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes an advisor profile, its project assignments and its photo: the
 * way to honor a request to delete personal data (Ley 1581).
 *
 * Once reservations exist (E4a), deleting an advisor who has reservations
 * must not leave them orphaned: E4a decides between blocking the deletion
 * and anonymizing the profile, and changes this action accordingly.
 */
class DeleteAdvisor
{
    public function handle(Advisor $advisor): void
    {
        $photo = $advisor->photo_path;

        DB::transaction(function () use ($advisor): void {
            $advisor->projects()->detach();
            $advisor->delete();
        });

        if ($photo !== null) {
            Storage::disk(config()->string('media.disk'))->delete($photo);
        }
    }
}
