<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An extension of a reservation's deadline by an administrator, with the
 * deadline before and after. Append-only: triggers reject UPDATE and DELETE.
 * The number of rows of a reservation is its number of extensions.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int $user_id
 * @property int $days
 * @property Carbon $expires_before UTC
 * @property Carbon $expires_after UTC
 * @property string $note
 * @property Carbon $occurred_at
 * @property-read User $user
 */
class ReservationExtension extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'expires_before' => 'datetime',
            'expires_after' => 'datetime',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
