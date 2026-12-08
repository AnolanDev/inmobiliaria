<?php

namespace App\Models;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Support\AreaInput;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A lot, house or apartment of a project. Never deleted: a unit created by
 * mistake is blocked with a note. The price is always area × value per m²,
 * rounded to the thousand (App\Support\UnitPrice and a CHECK). Every change
 * of status, price or identity is written to its append-only history.
 *
 * "Reserved" is not a stored status: it comes from the current reservations
 * (Reservation::current()).
 *
 * Not mass assignable: the actions in App\Actions\Units set every attribute.
 *
 * @property int $id
 * @property int $project_id
 * @property string $code
 * @property UnitType $type
 * @property string $area_m2 DECIMAL(12,2), e.g. "212.35"
 * @property int $price_per_m2 whole COP
 * @property bool $price_per_m2_is_custom
 * @property int $price whole COP
 * @property UnitStatus $status
 * @property string|null $description plain text
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 * @property-read Collection<int, UnitEvent> $events
 * @property-read Collection<int, UnitPriceChange> $priceChanges
 * @property-read Collection<int, UnitCorrection> $corrections
 * @property-read Collection<int, Reservation> $reservations
 * @property-read Reservation|null $currentReservation
 */
class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'available',
        'price_per_m2_is_custom' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => UnitType::class,
            'status' => UnitStatus::class,
            'area_m2' => 'decimal:2',
            'price_per_m2' => 'integer',
            'price_per_m2_is_custom' => 'boolean',
            'price' => 'integer',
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
     * @return HasMany<UnitEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(UnitEvent::class);
    }

    /**
     * @return HasMany<UnitPriceChange, $this>
     */
    public function priceChanges(): HasMany
    {
        return $this->hasMany(UnitPriceChange::class);
    }

    /**
     * @return HasMany<UnitCorrection, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(UnitCorrection::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * The reservation holding the unit now, if any (at most one: the unique
     * index on reservations.active_unit_id).
     *
     * @return HasOne<Reservation, $this>
     */
    public function currentReservation(): HasOne
    {
        return $this->hasOne(Reservation::class)->current();
    }

    /**
     * Whether a current reservation holds the unit. "Reserved" is never
     * stored: it is read from the reservations.
     */
    public function isReserved(): bool
    {
        return $this->currentReservation !== null;
    }

    /**
     * Units a client can buy now: available and without a current
     * reservation. One whose reservation passed its deadline counts even
     * before the scheduled expiry runs.
     *
     * @param  Builder<Unit>  $query
     */
    #[Scope]
    protected function forSale(Builder $query): void
    {
        $query->where('units.status', UnitStatus::Available)->whereDoesntHave('currentReservation');
    }

    public function areaHundredths(): int
    {
        return AreaInput::hundredthsFromDecimal($this->area_m2);
    }

    public function isSold(): bool
    {
        return $this->status === UnitStatus::Sold;
    }
}
