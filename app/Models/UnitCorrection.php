<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A correction of a unit's code or type. Append-only: triggers reject
 * UPDATE and DELETE.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $user_id
 * @property string $field code or type
 * @property string $old_value
 * @property string $new_value
 * @property string $note
 * @property Carbon $occurred_at
 * @property-read User $user
 */
class UnitCorrection extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
