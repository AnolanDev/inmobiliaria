<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationEventType;
use App\Models\Reservation;
use App\Models\ReservationExtension;
use App\Models\User;
use App\Support\HistoryNote;
use App\Support\ReservationDeadline;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Extends a current reservation (administrators only), always with a note:
 * the new deadline is the end of the day in Bogotá of the current deadline's
 * day plus the days added. The days per extension and the number of
 * extensions are capped (config/reservations.php). Each extension goes to
 * its own history, with the deadline before and after.
 */
class ExtendReservation
{
    public function __construct(
        private LockCurrentReservation $lockCurrentReservation,
        private ReservationHistory $history,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, mixed $days, string $note, User $actor): void
    {
        Gate::forUser($actor)->authorize('extend', $reservation);

        $maxDays = config()->integer('reservations.extensions.max_days');
        $days = is_numeric($days) && (int) $days == $days ? (int) $days : 0;

        if ($days < 1 || $days > $maxDays) {
            throw ValidationException::withMessages(['days' => __('Extend it by 1 to :max days.', ['max' => $maxDays])]);
        }

        $note = HistoryNote::validated($note);

        DB::transaction(function () use ($reservation, $days, $note, $actor): void {
            $locked = $this->lockCurrentReservation->handle($reservation);
            $maxCount = config()->integer('reservations.extensions.max_count');

            // A plain read after the locks: extensions are only written with the unit locked.
            if (ReservationExtension::query()->where('reservation_id', $locked->id)->count() >= $maxCount) {
                throw ValidationException::withMessages([
                    'reservation' => trans_choice('This reservation already had :count extension: convert it into a sale or release it.|This reservation already had :count extensions: convert it into a sale or release it.', $maxCount, ['count' => $maxCount]),
                ]);
            }

            $before = $locked->expires_at;
            $locked->expires_at = Carbon::instance(ReservationDeadline::for($before, $days));
            $locked->save();

            $this->history->extension($locked, $days, $before, $note, $actor);
            $this->history->event($locked, ReservationEventType::Extended, $note, $actor);

            $reservation->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }
}
