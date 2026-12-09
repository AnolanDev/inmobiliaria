<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationEventType;
use App\Models\Reservation;
use App\Models\ReservationEvent;
use App\Models\ReservationExtension;
use App\Models\ReservationTermChange;
use App\Models\User;
use DateTimeInterface;

/**
 * Writes the append-only histories of a reservation. Called inside the
 * same transaction as the change it records.
 */
class ReservationHistory
{
    /**
     * @param  User|null  $actor  null when the system does it (expiry)
     */
    public function event(Reservation $reservation, ReservationEventType $event, string $note, ?User $actor): void
    {
        (new ReservationEvent)->forceFill([
            'reservation_id' => $reservation->id,
            'unit_id' => $reservation->unit_id,
            'event' => $event,
            'user_id' => $actor?->id,
            'note' => $note,
            'occurred_at' => now(),
        ])->save();
    }

    public function extension(Reservation $reservation, int $days, DateTimeInterface $before, string $note, User $actor): void
    {
        (new ReservationExtension)->forceFill([
            'reservation_id' => $reservation->id,
            'user_id' => $actor->id,
            'days' => $days,
            'expires_before' => $before,
            'expires_after' => $reservation->expires_at,
            'note' => $note,
            'occurred_at' => now(),
        ])->save();
    }

    /**
     * @param  array{agreed_price: int, reservation_amount: int, down_payment_percent: int, down_payment_installments: int, balance_installments: int}  $before
     */
    public function termChange(Reservation $reservation, array $before, string $note, User $actor): void
    {
        $after = $reservation->terms();
        $row = ['reservation_id' => $reservation->id, 'user_id' => $actor->id, 'note' => $note, 'occurred_at' => now()];

        foreach ($before as $term => $value) {
            $row["{$term}_before"] = $value;
            $row["{$term}_after"] = $after[$term];
        }

        (new ReservationTermChange)->forceFill($row)->save();
    }
}
