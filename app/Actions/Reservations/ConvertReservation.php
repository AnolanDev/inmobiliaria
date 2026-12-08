<?php

namespace App\Actions\Reservations;

use App\Actions\Units\UnitHistory;
use App\Enums\ReservationEventType;
use App\Enums\ReservationStatus;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Support\HistoryNote;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Converts a current reservation into a sale (administrators only), always
 * with a note. In one transaction, with the unit locked: the reservation
 * becomes converted with its event, and the unit becomes sold with its
 * event pointing to the reservation. If anything fails, nothing is saved.
 * The note goes only to the reservation's history: the unit's history is
 * seen by every role, and a free-text note may mention the client.
 *
 * The sale price is the reservation's agreed price; the unit's price does
 * not change, even if it differs.
 */
class ConvertReservation
{
    public function __construct(
        private LockCurrentReservation $lockCurrentReservation,
        private ReservationHistory $history,
        private UnitHistory $unitHistory,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, string $note, User $actor): void
    {
        Gate::forUser($actor)->authorize('convert', $reservation);

        $note = HistoryNote::validated($note);

        DB::transaction(function () use ($reservation, $note, $actor): void {
            $locked = $this->lockCurrentReservation->handle($reservation);
            $unit = $locked->unit;

            if ($unit->status !== UnitStatus::Available) {
                throw ValidationException::withMessages([
                    'reservation' => __('The unit is :status: it cannot be sold.', ['status' => mb_strtolower($unit->status->label())]),
                ]);
            }

            $locked->status = ReservationStatus::Converted;
            $locked->save();
            $this->history->event($locked, ReservationEventType::Converted, $note, $actor);

            $unit->status = UnitStatus::Sold;
            $unit->save();
            // The person's note stays in the reservation's history (owner and
            // administrators); the unit's history is seen by every role.
            $this->unitHistory->status($unit, UnitStatus::Available, UnitStatus::Sold, __('Sold through reservation #:id.', ['id' => $locked->id]), $actor, $locked);

            $reservation->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }
}
