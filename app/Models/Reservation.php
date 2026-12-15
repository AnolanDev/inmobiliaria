<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\ReservationStatus;
use App\Support\InstallmentPlan;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A unit held for a client once their payment is received. It keeps a copy
 * of the sale terms at that moment, so later changes to the unit or the
 * project never alter what was agreed; only administrators change them
 * afterwards (negotiated terms, with their own history).
 *
 * The client's data is personal (Ley 1581): only the owner advisor and
 * administrators see it (ReservationPolicy::viewClientData). Those columns
 * are hidden from serialization.
 *
 * Not mass assignable: the actions in App\Actions\Reservations set every
 * attribute.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $user_id the owner advisor
 * @property string $client_name
 * @property DocumentType $client_document_type
 * @property string $client_document_number
 * @property string $client_phone +57 and ten digits
 * @property string|null $client_email
 * @property Carbon $client_consent_at
 * @property int $agreed_price whole COP
 * @property int $reservation_amount whole COP
 * @property int $down_payment_percent
 * @property int $down_payment_installments
 * @property int $balance_installments
 * @property int $amount_received whole COP
 * @property Carbon $received_on
 * @property Carbon $reserved_at UTC
 * @property Carbon $expires_at UTC, the end of a day in Bogotá
 * @property ReservationStatus $status
 * @property int|null $active_unit_id generated: unit_id while active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read User $user
 * @property-read Collection<int, ReservationEvent> $events
 * @property-read Collection<int, ReservationTermChange> $termChanges
 * @property-read Collection<int, ReservationExtension> $extensions
 */
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    /** The client's personal data never leaves through serialization. */
    public const CLIENT_COLUMNS = [
        'client_name',
        'client_document_type',
        'client_document_number',
        'client_phone',
        'client_email',
        'client_consent_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = self::CLIENT_COLUMNS;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_document_type' => DocumentType::class,
            'client_consent_at' => 'datetime',
            'agreed_price' => 'integer',
            'reservation_amount' => 'integer',
            'down_payment_percent' => 'integer',
            'down_payment_installments' => 'integer',
            'balance_installments' => 'integer',
            'amount_received' => 'integer',
            'received_on' => 'date',
            'reserved_at' => 'datetime',
            'expires_at' => 'datetime',
            'status' => ReservationStatus::class,
            'active_unit_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * The owner advisor (or administrator) of the reservation.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ReservationEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ReservationEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * @return HasMany<ReservationTermChange, $this>
     */
    public function termChanges(): HasMany
    {
        return $this->hasMany(ReservationTermChange::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * @return HasMany<ReservationExtension, $this>
     */
    public function extensions(): HasMany
    {
        return $this->hasMany(ReservationExtension::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * Reservations that hold their unit now: active and before their
     * deadline. One whose deadline passed is not current even if the
     * scheduled expiry has not run yet.
     *
     * @param  Builder<Reservation>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->where('reservations.status', ReservationStatus::Active)
            ->where('reservations.expires_at', '>', now());
    }

    /**
     * Reservations whose deadline passed: expired, or still active because
     * the scheduled expiry has not run yet.
     *
     * @param  Builder<Reservation>  $query
     */
    #[Scope]
    protected function pastDeadline(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('reservations.status', ReservationStatus::Expired)
            ->orWhere(fn (Builder $query) => $query
                ->where('reservations.status', ReservationStatus::Active)
                ->where('reservations.expires_at', '<=', now())));
    }

    public function isCurrent(): bool
    {
        return $this->status === ReservationStatus::Active && $this->expires_at->isFuture();
    }

    /**
     * The status to show: an active reservation whose deadline passed is
     * shown as expired even before the scheduled expiry marks it.
     */
    public function displayStatus(): ReservationStatus
    {
        return $this->status === ReservationStatus::Active && ! $this->isCurrent()
            ? ReservationStatus::Expired
            : $this->status;
    }

    /**
     * Calendar days in Bogotá until the deadline's day: 0 when it ends
     * today. Only meaningful while current.
     */
    public function daysLeft(): int
    {
        $timezone = config()->string('app.display_timezone');

        return (int) now()->setTimezone($timezone)->startOfDay()
            ->diffInDays($this->expires_at->copy()->setTimezone($timezone)->startOfDay());
    }

    /**
     * The payment plan of the agreed terms (the reservation's copy, never
     * the project's current terms).
     */
    public function installmentPlan(): InstallmentPlan
    {
        return InstallmentPlan::for(
            $this->agreed_price,
            $this->reservation_amount,
            $this->down_payment_percent,
            $this->down_payment_installments,
            $this->balance_installments,
        );
    }

    /**
     * The agreed terms, as the term history stores them.
     *
     * @return array{agreed_price: int, reservation_amount: int, down_payment_percent: int, down_payment_installments: int, balance_installments: int}
     */
    public function terms(): array
    {
        return [
            'agreed_price' => $this->agreed_price,
            'reservation_amount' => $this->reservation_amount,
            'down_payment_percent' => $this->down_payment_percent,
            'down_payment_installments' => $this->down_payment_installments,
            'balance_installments' => $this->balance_installments,
        ];
    }
}
