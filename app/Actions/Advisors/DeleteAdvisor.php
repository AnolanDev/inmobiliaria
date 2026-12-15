<?php

namespace App\Actions\Advisors;

use App\Models\Advisor;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Deletes an advisor profile, its project assignments and its photo: the
 * way to honor a request to delete personal data (Ley 1581).
 *
 * A profile whose account has reservations (in any status) is never
 * deleted: reservations are business records to keep. It can be made
 * private instead, which takes it off the public site.
 */
class DeleteAdvisor
{
    /**
     * @throws ValidationException on "advisor" when its account has reservations
     */
    public function handle(Advisor $advisor): void
    {
        $photo = $advisor->photo_path;

        DB::transaction(function () use ($advisor): void {
            if (self::accountHasReservations($advisor->user_id)) {
                throw ValidationException::withMessages([
                    'advisor' => __('This advisor has registered reservations and cannot be deleted. You can make the profile private to take it off the site.'),
                ]);
            }

            $advisor->projects()->detach();
            $advisor->delete();
        });

        if ($photo !== null) {
            Storage::disk(config()->string('media.disk'))->delete($photo);
        }
    }

    /**
     * Whether the account has reservations, locking the account's row first:
     * a new reservation checks its foreign key against that row, so it waits
     * for this transaction (or this one waits for it and then sees it). Must
     * run inside a transaction, before any plain read.
     */
    public static function accountHasReservations(?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        User::query()->whereKey($userId)->lockForUpdate()->value('id');

        return Reservation::query()->where('user_id', $userId)->exists();
    }
}
