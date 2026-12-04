<?php

namespace App\Models;

use App\Enums\Zone;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Not mass assignable: SaveProject sets every attribute explicitly.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int|null $municipality_id
 * @property Zone|null $zone
 * @property string|null $description Markdown
 * @property int|null $reservation_amount whole COP
 * @property int|null $down_payment_percent fixed for every unit
 * @property int|null $down_payment_installments monthly; 1 = a single payment
 * @property int|null $balance_installments monthly, start after the down payment
 * @property int $reservation_days how long a reservation holds a unit (internal rule)
 * @property Carbon|null $published_at
 * @property int|null $legacy_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipality|null $municipality
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    public const DEFAULT_RESERVATION_DAYS = 8;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'reservation_days' => self::DEFAULT_RESERVATION_DAYS,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'zone' => Zone::class,
            'reservation_amount' => 'integer',
            'down_payment_percent' => 'integer',
            'down_payment_installments' => 'integer',
            'balance_installments' => 'integer',
            'reservation_days' => 'integer',
            'published_at' => 'datetime',
            'legacy_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * What a project still lacks before it can be published (empty when it
     * is complete). Kept in step with the projects_published_is_complete
     * CHECK constraint.
     *
     * @return list<string> translated field names
     */
    public function missingForPublication(): array
    {
        $required = [
            'municipality_id' => __('Municipality'),
            'zone' => __('Zone'),
            'reservation_amount' => __('Reservation amount'),
            'down_payment_percent' => __('Down payment (%)'),
            'down_payment_installments' => __('Number of down payment installments'),
            'balance_installments' => __('Number of balance installments'),
        ];

        return array_values(array_filter(
            $required,
            fn (string $field): bool => $this->getAttribute($field) === null,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * Description as HTML: Markdown with any raw HTML stripped and unsafe
     * links (javascript:, data:…) removed. Descriptions are usually written
     * one line per row, so every single line break becomes a <br>.
     */
    public function descriptionHtml(): string
    {
        return (string) Str::markdown((string) $this->description, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }

    /**
     * @param  Builder<Project>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }
}
