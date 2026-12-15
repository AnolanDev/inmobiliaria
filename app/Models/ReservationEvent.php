<?php

namespace App\Models;

use App\Enums\ReservationEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something that happened to a reservation. Append-only: triggers reject
 * UPDATE and DELETE.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int $unit_id
 * @property ReservationEventType $event
 * @property int|null $user_id null when the system expired the reservation
 * @property string $note
 * @property Carbon $occurred_at
 * @property-read Reservation $reservation
 * @property-read User|null $user
 */
class ReservationEvent extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => ReservationEventType::class,
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
