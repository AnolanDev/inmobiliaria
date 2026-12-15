<?php

namespace App\Actions\Reservations;

use App\Actions\Units\LockUnit;
use App\Models\Reservation;
use Illuminate\Validation\ValidationException;

/**
 * Inside a transaction: locks the reservation's unit without waiting, then
 * the reservation's row, and checks that it is still current. Unit first,
 * then reservation, as every action that writes reservations; both are
 * locking reads by primary key (no gap locks), so they see the latest
 * committed rows. The locked unit is set as the reservation's relation.
 */
class LockCurrentReservation
{
    public function __construct(private LockUnit $lockUnit) {}

    /**
     * @throws ValidationException on "unit" when someone else holds the unit, on "reservation" when it is not current
     */
    public function handle(Reservation $reservation): Reservation
    {
        // unit_id never changes: reading it from the model the person saw is safe.
        $unit = $this->lockUnit->handle($reservation->unit_id);
        $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isCurrent()) {
            throw ValidationException::withMessages([
                'reservation' => __('This reservation is no longer current: it is :status.', ['status' => mb_strtolower($locked->displayStatus()->label())]),
            ]);
        }

        return $locked->setRelation('unit', $unit);
    }
}
