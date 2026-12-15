<?php

namespace App\Models;

use App\Enums\UnitStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A change of a unit's status. Append-only: triggers reject UPDATE and
 * DELETE.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $user_id
 * @property UnitStatus|null $from_status null when the unit was created
 * @property UnitStatus $to_status
 * @property string $note
 * @property int|null $reservation_id
 * @property Carbon $occurred_at
 * @property-read User $user
 */
class UnitEvent extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => UnitStatus::class,
            'to_status' => UnitStatus::class,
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
