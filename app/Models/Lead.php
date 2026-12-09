<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Enums\VisitPreference;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A visit request from the public site ("Agende su visita"). The visitor's
 * data is personal (Ley 1581): only the assigned advisor and administrators
 * see it (LeadPolicy::viewContactData), and it never leaves through
 * serialization. The IP is never stored.
 *
 * Not mass assignable: the actions in App\Actions\Leads set every attribute.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $unit_id when it was asked from a unit's page
 * @property string $name
 * @property string $phone +57 and a mobile's ten digits
 * @property string|null $email
 * @property VisitPreference $preference
 * @property string|null $message
 * @property LeadStatus $status
 * @property int|null $assigned_user_id
 * @property int $privacy_policy_id the version the visitor accepted
 * @property Carbon $privacy_accepted_at
 * @property Carbon $last_activity_at UTC; retention counts from it
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 * @property-read Unit|null $unit
 * @property-read User|null $assignedUser
 * @property-read PrivacyPolicy $privacyPolicy
 * @property-read Collection<int, LeadEvent> $events
 */
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory;

    /** The visitor's personal data never leaves through serialization. */
    public const CONTACT_COLUMNS = ['name', 'phone', 'email', 'message'];

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var list<string> */
    protected $hidden = self::CONTACT_COLUMNS;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'new',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preference' => VisitPreference::class,
            'status' => LeadStatus::class,
            'privacy_accepted_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @return BelongsTo<PrivacyPolicy, $this>
     */
    public function privacyPolicy(): BelongsTo
    {
        return $this->belongsTo(PrivacyPolicy::class);
    }

    /**
     * Newest first.
     *
     * @return HasMany<LeadEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(LeadEvent::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }
}
