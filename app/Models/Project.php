<?php

namespace App\Models;

use App\Enums\UnitStatus;
use App\Enums\VideoSource;
use App\Enums\Zone;
use App\Support\InstallmentPlan;
use App\Support\SafeMarkdown;
use App\Support\VideoLink;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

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
 * @property int|null $reference_price_per_m2 whole COP, new units take it; the site shows it as "Valor del m²"
 * @property VideoSource $video_source
 * @property string|null $video_provider youtube or vimeo, for a link
 * @property string|null $video_external_id the video's id at its provider
 * @property string|null $video_path uploaded .mp4 on the media disk
 * @property string|null $video_poster_path null: the cover photo
 * @property string|null $legacy_video_path
 * @property float|null $latitude
 * @property float|null $longitude
 * @property Carbon|null $published_at
 * @property int|null $legacy_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipality|null $municipality
 * @property-read Collection<int, ProjectMedia> $photos
 * @property-read ProjectMedia|null $cover
 * @property-read Collection<int, Unit> $units
 * @property-read Collection<int, Advisor> $advisors
 * @property-read Collection<int, Amenity> $amenities
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    public const DEFAULT_RESERVATION_DAYS = 8;

    /**
     * What the public site may read: never reservation_days (an internal
     * rule), the import ids or created_at. updated_at is the sitemap's
     * lastmod.
     */
    public const PUBLIC_COLUMNS = [
        'id', 'name', 'slug', 'municipality_id', 'zone', 'description',
        'reservation_amount', 'down_payment_percent', 'down_payment_installments', 'balance_installments',
        'reference_price_per_m2', 'video_source', 'video_provider', 'video_external_id', 'video_path',
        'video_poster_path', 'latitude', 'longitude', 'published_at', 'updated_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'reservation_days' => self::DEFAULT_RESERVATION_DAYS,
        'video_source' => 'none',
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
            'reference_price_per_m2' => 'integer',
            'published_at' => 'datetime',
            'legacy_id' => 'integer',
            'video_source' => VideoSource::class,
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    /**
     * The only way the public site reads projects: published ones, with their
     * public columns only.
     *
     * @return Builder<Project>
     */
    public static function forPublicSite(): Builder
    {
        return self::query()
            ->select(array_map(fn (string $column): string => 'projects.'.$column, self::PUBLIC_COLUMNS))
            ->published();
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * The project's amenities in the order chosen for it.
     *
     * @return BelongsToMany<Amenity, $this, AmenityProject, 'pivot'>
     */
    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class)
            ->using(AmenityProject::class)
            ->withPivot('status', 'sort_order')
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderBy('amenities.sort_order');
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /**
     * Units by status as people read them: an available unit with a current
     * reservation counts as reserved, not as available.
     *
     * @return array{available: int, reserved: int, blocked: int, sold: int}
     */
    public function unitCounts(): array
    {
        $stored = $this->units()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $reserved = $this->units()->where('status', UnitStatus::Available)->whereHas('currentReservation')->count();

        return [
            'available' => (int) ($stored[UnitStatus::Available->value] ?? 0) - $reserved,
            'reserved' => $reserved,
            'blocked' => (int) ($stored[UnitStatus::Blocked->value] ?? 0),
            'sold' => (int) ($stored[UnitStatus::Sold->value] ?? 0),
        ];
    }

    /**
     * Photos in gallery order.
     *
     * @return HasMany<ProjectMedia, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ProjectMedia::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasOne<ProjectMedia, $this>
     */
    public function cover(): HasOne
    {
        return $this->hasOne(ProjectMedia::class)->where('is_cover', true);
    }

    /**
     * Advisors who attend the project, in the order chosen for it (then the
     * general order). The public site uses Advisor::forPublicSite($project)
     * instead: it leaves out the advisors who are not public.
     *
     * @return BelongsToMany<Advisor, $this>
     */
    public function advisors(): BelongsToMany
    {
        return $this->belongsToMany(Advisor::class)
            ->withPivot('sort_order')
            ->orderByPivot('sort_order')
            ->orderBy('advisors.sort_order')
            ->orderBy('advisors.name');
    }

    /**
     * The YouTube/Vimeo video, when the video is a link.
     */
    public function videoLink(): ?VideoLink
    {
        if ($this->video_source !== VideoSource::Link || $this->video_provider === null || $this->video_external_id === null) {
            return null;
        }

        return new VideoLink($this->video_provider, $this->video_external_id);
    }

    public function videoUrl(): ?string
    {
        return $this->video_source === VideoSource::Upload && $this->video_path !== null
            ? Storage::disk(config()->string('media.disk'))->url($this->video_path)
            : null;
    }

    /**
     * The video's own poster or, without one, the cover photo.
     */
    public function videoPosterUrl(): ?string
    {
        if ($this->video_poster_path !== null) {
            return Storage::disk(config()->string('media.disk'))->url($this->video_poster_path);
        }

        return $this->cover?->webUrl();
    }

    public function hasMapLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * What a project still lacks before it can be published (empty when it
     * is complete). Kept in step with the projects_published_is_complete
     * CHECK constraint, except the cover photo: photos live in another
     * table, so that rule is enforced by the application only.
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

        $missing = array_values(array_filter(
            $required,
            fn (string $field): bool => $this->getAttribute($field) === null,
            ARRAY_FILTER_USE_KEY,
        ));

        if (! $this->cover()->exists()) {
            $missing[] = __('Cover photo');
        }

        return $missing;
    }

    /**
     * Whether the fixed sale terms are all set, so a unit's payment plan can
     * be calculated.
     */
    public function hasCompleteSaleTerms(): bool
    {
        return $this->reservation_amount !== null
            && $this->down_payment_percent !== null
            && $this->down_payment_installments !== null
            && $this->balance_installments !== null;
    }

    /**
     * The payment plan for a unit price under the project's sale terms, or
     * null while they are incomplete or the reservation is not below the
     * price.
     */
    public function installmentPlanFor(int $price): ?InstallmentPlan
    {
        if (! $this->hasCompleteSaleTerms()) {
            return null;
        }

        try {
            return InstallmentPlan::for(
                $price,
                (int) $this->reservation_amount,
                (int) $this->down_payment_percent,
                (int) $this->down_payment_installments,
                (int) $this->balance_installments,
            );
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Description as HTML: Markdown with any raw HTML stripped and unsafe
     * links (javascript:, data:…) removed. Descriptions are usually written
     * one line per row, so every single line break becomes a <br>.
     */
    public function descriptionHtml(): string
    {
        return SafeMarkdown::toHtml($this->description);
    }

    /**
     * The description as plain text on one line, for meta tags; without
     * description, the project and its place.
     */
    public function plainDescription(): string
    {
        $text = html_entity_decode(strip_tags($this->descriptionHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text !== '') {
            return $text;
        }

        return $this->municipality === null
            ? $this->name
            : __(':project in :place', ['project' => $this->name, 'place' => $this->municipality->name.', '.$this->municipality->department->name]);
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
