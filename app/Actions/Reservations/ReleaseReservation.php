<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationEventType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Support\HistoryNote;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Releases a current reservation (the owner advisor or an administrator),
 * always with a note: the unit is available again. Returning the money is
 * not recorded by the system; the note explains it.
 */
class ReleaseReservation
{
    public function __construct(
        private LockCurrentReservation $lockCurrentReservation,
        private ReservationHistory $history,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, string $note, User $actor): void
    {
        Gate::forUser($actor)->authorize('release', $reservation);

        $note = HistoryNote::validated($note);

        DB::transaction(function () use ($reservation, $note, $actor): void {
            $locked = $this->lockCurrentReservation->handle($reservation);

            $locked->status = ReservationStatus::Released;
            $locked->save();
            $this->history->event($locked, ReservationEventType::Released, $note, $actor);

            $reservation->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }
}
