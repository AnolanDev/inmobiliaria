<?php

namespace App\Models;

use App\Enums\DeedType;
use App\Enums\ProjectServiceType;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Enums\VideoSource;
use App\Enums\Zone;
use App\Support\InstallmentPlan;
use App\Support\SafeMarkdown;
use App\Support\VideoLink;
use Closure;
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
 * @property string|null $summary up to 280 characters, plain text
 * @property DeedType|null $deed_type legal details: only administrators change them
 * @property string|null $deed_type_other the deed when it is "other"
 * @property string|null $subdivision_license_number
 * @property Carbon|null $subdivision_license_date a calendar date (Format::calendarDate)
 * @property string|null $brochure_path PDF on the private brochure disk; never public
 * @property int|null $brochure_kilobytes
 * @property string|null $masterplan_path WebP on the media disk
 * @property string|null $masterplan_thumb_path
 * @property int|null $masterplan_width
 * @property int|null $masterplan_height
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
 * @property int $sort_order place in the manual order of the public site (the id breaks ties); drafts have theirs too
 * @property int|null $featured_slot 1 to MAX_FEATURED while featured on the home page cover; the slot orders nothing
 * @property int|null $legacy_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipality|null $municipality
 * @property-read Collection<int, ProjectMedia> $photos
 * @property-read ProjectMedia|null $cover
 * @property-read Collection<int, Unit> $units
 * @property-read Collection<int, Advisor> $advisors
 * @property-read Collection<int, Amenity> $amenities
 * @property-read Collection<int, ProjectService> $services
 * @property-read Collection<int, ProjectTravelTime> $travelTimes
 * @property-read Collection<int, ProjectPriceInclusion> $priceInclusions
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    public const DEFAULT_RESERVATION_DAYS = 8;

    /**
     * Featured projects at most: the slots 1 to 5 of featured_slot, unique
     * and checked by the database.
     */
    public const MAX_FEATURED = 5;

    /**
     * What the public site may read: never reservation_days (an internal
     * rule), the import ids, created_at or brochure_path (the brochure is
     * served by a route; brochure_kilobytes says there is one). updated_at
     * is the sitemap's lastmod.
     */
    public const PUBLIC_COLUMNS = [
        'id', 'name', 'slug', 'municipality_id', 'zone', 'description',
        'reservation_amount', 'down_payment_percent', 'down_payment_installments', 'balance_installments',
        'reference_price_per_m2', 'video_source', 'video_provider', 'video_external_id', 'video_path',
        'video_poster_path', 'latitude', 'longitude', 'published_at', 'updated_at',
        'summary', 'deed_type', 'deed_type_other', 'subdivision_license_number', 'subdivision_license_date',
        'brochure_kilobytes', 'masterplan_path', 'masterplan_thumb_path', 'masterplan_width', 'masterplan_height',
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
            'sort_order' => 'integer',
            'featured_slot' => 'integer',
            'legacy_id' => 'integer',
            'video_source' => VideoSource::class,
            'latitude' => 'float',
            'longitude' => 'float',
            'deed_type' => DeedType::class,
            'subdivision_license_date' => 'date',
            'brochure_kilobytes' => 'integer',
            'masterplan_width' => 'integer',
            'masterplan_height' => 'integer',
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
     * The projects of the home page cover, read for the public site: the
     * featured published ones in the manual order (at most MAX_FEATURED);
     * without any, the first published one of that order; without published
     * projects, none. A featured draft never shows.
     *
     * @return Collection<int, Project>
     */
    public static function homeCovers(): Collection
    {
        $covers = fn (): Builder => self::forPublicSite()->with(['cover', 'municipality'])->inSiteOrder();

        $featured = $covers()->whereNotNull('projects.featured_slot')->get();

        return $featured->isNotEmpty() ? $featured : $covers()->limit(1)->get();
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
     * Services and infrastructure, in the order of ProjectServiceType.
     *
     * @return HasMany<ProjectService, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(ProjectService::class)
            ->orderByRaw('FIELD(service, '.implode(', ', array_map(fn (ProjectServiceType $type): string => "'".$type->value."'", ProjectServiceType::cases())).')');
    }

    /**
     * @return HasMany<ProjectTravelTime, $this>
     */
    public function travelTimes(): HasMany
    {
        return $this->hasMany(ProjectTravelTime::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<ProjectPriceInclusion, $this>
     */
    public function priceInclusions(): HasMany
    {
        return $this->hasMany(ProjectPriceInclusion::class)->orderBy('sort_order');
    }

    public function hasBrochure(): bool
    {
        return $this->brochure_kilobytes !== null;
    }

    public function masterplanUrl(): ?string
    {
        return $this->masterplan_path === null ? null : Storage::disk(config()->string('media.disk'))->url($this->masterplan_path);
    }

    public function masterplanThumbUrl(): ?string
    {
        return $this->masterplan_thumb_path === null ? null : Storage::disk(config()->string('media.disk'))->url($this->masterplan_thumb_path);
    }

    /**
     * The deed as read on the site: the type, or the text written for "other".
     */
    public function deedLabel(): ?string
    {
        return $this->deed_type === DeedType::Other ? $this->deed_type_other : $this->deed_type?->label();
    }

    /**
     * The deed in the facts strip of the project page, after "Escritura":
     * "Individual", "En trámite", or the text written for "other".
     */
    public function deedShortLabel(): ?string
    {
        return $this->deed_type === DeedType::Other ? $this->deed_type_other : $this->deed_type?->shortLabel();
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
     * The manual order of the public site ("Orden en el sitio"), with the id
     * as tiebreaker.
     *
     * @param  Builder<Project>  $query
     */
    #[Scope]
    protected function inSiteOrder(Builder $query): void
    {
        $query->orderBy('projects.sort_order')->orderBy('projects.id');
    }

    /**
     * @param  Builder<Project>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /**
     * What a project card shows (components/site/project-card): the units
     * for sale now (Unit::forSale()), counted as available_units and with
     * their lowest_price, narrowed by $narrowUnits (the catalog's unit
     * filters); the lot sizes of every unit for sale (smallest_area,
     * largest_area and units_not_lots); the cover, the place and the
     * amenities. Aggregates in subqueries and eager loads: the same number
     * of queries for any number of cards.
     *
     * @param  Builder<Project>  $query
     * @param  (Closure(Builder<Unit>): void)|null  $narrowUnits
     */
    #[Scope]
    protected function withCardData(Builder $query, ?Closure $narrowUnits = null): void
    {
        $forSale = function (Builder $units) use ($narrowUnits): void {
            self::keepForSale($units);

            if ($narrowUnits !== null) {
                $narrowUnits($units);
            }
        };
        $anyForSale = fn (Builder $units) => self::keepForSale($units);
        $notLotsForSale = fn (Builder $units) => self::keepForSale($units)->where('units.type', '<>', UnitType::Lot);

        $query
            ->withCount(['units as available_units' => $forSale])
            ->withMin(['units as lowest_price' => $forSale], 'price')
            ->withMin(['units as smallest_area' => $anyForSale], 'area_m2')
            ->withMax(['units as largest_area' => $anyForSale], 'area_m2')
            ->withCount(['units as units_not_lots' => $notLotsForSale])
            ->with(['cover', 'municipality.department', 'amenities']);
    }

    /**
     * @param  Builder<Unit>  $units
     * @return Builder<Unit>
     */
    private static function keepForSale(Builder $units): Builder
    {
        return $units->forSale();
    }
}
