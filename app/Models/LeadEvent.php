<?php

namespace App\Models;

use App\Enums\LeadEventType;
use App\Enums\LeadStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a visit request's history: append-only (triggers), deleted
 * only with its request (cascade). The note is free text and may mention
 * the visitor: it is shown only where the request's contact data is.
 *
 * @property int $id
 * @property int $lead_id
 * @property LeadEventType $event
 * @property LeadStatus|null $status the new status, for status_changed
 * @property int|null $assigned_user_id the advisor, for assigned (null: unassigned)
 * @property int|null $user_id who did it; null for the visitor or the system
 * @property string|null $note
 * @property Carbon $occurred_at UTC
 * @property-read User|null $user
 * @property-read User|null $assignedUser
 */
class LeadEvent extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** The note may carry the visitor's message: it never leaves through serialization. */
    protected $hidden = ['note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => LeadEventType::class,
            'status' => LeadStatus::class,
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * Records an event, now, on the request.
     */
    public static function record(Lead $lead, LeadEventType $event, ?User $by, ?string $note = null, ?LeadStatus $status = null, ?int $assignedUserId = null): self
    {
        $row = new self;
        $row->forceFill([
            'lead_id' => $lead->id,
            'event' => $event,
            'status' => $status,
            'assigned_user_id' => $assignedUserId,
            'user_id' => $by?->id,
            'note' => $note,
            'occurred_at' => now(),
        ])->save();

        return $row;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
