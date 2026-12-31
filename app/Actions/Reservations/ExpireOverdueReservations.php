<?php

namespace App\Actions\Reservations;

use App\Actions\Units\LockUnit;
use App\Enums\ReservationEventType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks as expired the active reservations whose deadline passed, each
 * with its system event (no user). One short transaction per reservation:
 * its unit is locked first without waiting (unit first, then reservation,
 * as every other action), then a conditional UPDATE by primary key, and the
 * event only if the row changed. A unit someone else holds is skipped: the
 * next run takes it. Running it twice changes nothing more.
 *
 * Only the stored status depends on this: availability is always read from
 * Reservation::current(), so an overdue reservation already stops holding
 * its unit before this runs.
 */
class ExpireOverdueReservations
{
    public function __construct(
        private LockUnit $lockUnit,
        private ReservationHistory $history,
    ) {}

    /**
     * @return array{expired: int, skipped: int}
     */
    public function handle(): array
    {
        $result = ['expired' => 0, 'skipped' => 0];

        $overdue = Reservation::query()
            ->where('status', ReservationStatus::Active)
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->get(['id', 'unit_id']);

        foreach ($overdue as $candidate) {
            try {
                $expired = DB::transaction(function () use ($candidate): bool {
                    $this->lockUnit->handle($candidate->unit_id);

                    $changed = Reservation::query()
                        ->whereKey($candidate->id)
                        ->where('status', ReservationStatus::Active)
                        ->where('expires_at', '<=', now())
                        ->update(['status' => ReservationStatus::Expired, 'updated_at' => now()]);

                    if ($changed !== 1) {
                        return false;
                    }

                    $this->history->event($candidate, ReservationEventType::Expired, __('Expired: its deadline passed.'), null);

                    return true;
                });
            } catch (ValidationException) {
                // LockUnit: someone else holds the unit right now.
                $result['skipped']++;

                continue;
            }

            if ($expired) {
                $result['expired']++;
            }
        }

        return $result;
    }
}
