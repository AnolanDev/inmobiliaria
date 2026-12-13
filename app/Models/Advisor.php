<?php

namespace App\Models;

use App\Enums\SocialNetwork;
use Database\Factories\AdvisorFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * An advisor's profile. Phone, WhatsApp, email and social links are personal
 * data (Ley 1581): the public site reads advisors only through
 * forPublicSite(), which returns public advisors only.
 *
 * Not mass assignable: SaveAdvisor sets every attribute explicitly.
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone +57 and ten digits
 * @property string|null $whatsapp +57 and a ten-digit mobile
 * @property string|null $photo_path vertical (4:5) WebP on the media disk, cropped from the top
 * @property array<string, string>|null $social_links network value => URL
 * @property bool $is_public
 * @property Carbon|null $public_authorized_at last authorization to publish contact data
 * @property int $sort_order the manual order of the public site ("Orden en el sitio"), changed only with MoveAdvisor
 * @property int|null $featured_slot 1 to MAX_FEATURED while featured on the advisors page; the slot orders nothing
 * @property int|null $user_id
 * @property int|null $legacy_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Collection<int, Project> $projects
 */
class Advisor extends Model
{
    /** @use HasFactory<AdvisorFactory> */
    use HasFactory;

    /**
     * What the public site may read: never the panel account, the import id
     * or the authorization record.
     */
    public const PUBLIC_COLUMNS = ['id', 'name', 'email', 'phone', 'whatsapp', 'photo_path', 'social_links', 'sort_order', 'featured_slot'];

    /**
     * Featured advisors of the advisors page: a slot from 1 to 3, unique and
     * checked by the database (advisors_featured_slot_valid).
     */
    public const MAX_FEATURED = 3;

    private const ANY_PUBLIC_REQUEST_KEY = 'advisors.any_public';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_public' => false,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'is_public' => 'boolean',
            'public_authorized_at' => 'datetime',
            'sort_order' => 'integer',
            'featured_slot' => 'integer',
            'legacy_id' => 'integer',
        ];
    }

    /**
     * The only way the public site gets advisors: public ones only, with the
     * public columns only. With a project, only those who attend it, in the
     * order chosen for that project ("Elegir asesores"); otherwise, in the
     * general order.
     *
     * @return Builder<Advisor>
     */
    public static function forPublicSite(?Project $project = null): Builder
    {
        return self::query()
            ->select(array_map(fn (string $column): string => 'advisors.'.$column, self::PUBLIC_COLUMNS))
            ->where('advisors.is_public', true)
            ->when($project !== null, fn (Builder $query) => $query
                ->join('advisor_project', 'advisor_project.advisor_id', '=', 'advisors.id')
                ->where('advisor_project.project_id', $project?->id)
                ->orderBy('advisor_project.sort_order'))
            ->orderBy('advisors.sort_order')
            ->orderBy('advisors.name')
            ->orderBy('advisors.id');
    }

    /**
     * Whether any advisor is public, read once per request: the site's menu
     * and the sitemap link to the advisors page only then.
     */
    public static function anyPublic(): bool
    {
        $attributes = request()->attributes;

        if (! $attributes->has(self::ANY_PUBLIC_REQUEST_KEY)) {
            $attributes->set(self::ANY_PUBLIC_REQUEST_KEY, self::query()->where('is_public', true)->exists());
        }

        return (bool) $attributes->get(self::ANY_PUBLIC_REQUEST_KEY);
    }

    /**
     * The manual order of the public site ("Orden en el sitio"), with the
     * name and the id as tiebreakers.
     *
     * @param  Builder<Advisor>  $query
     */
    #[Scope]
    protected function inSiteOrder(Builder $query): void
    {
        $query->orderBy('advisors.sort_order')->orderBy('advisors.name')->orderBy('advisors.id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path === null ? null : Storage::disk(config()->string('media.disk'))->url($this->photo_path);
    }

    /**
     * Social links in the order of SocialNetwork.
     *
     * @return array<string, array{label: string, url: string}> network value => label and URL
     */
    public function socialLinks(): array
    {
        $links = [];

        foreach (SocialNetwork::cases() as $network) {
            $url = $this->social_links[$network->value] ?? null;

            if (is_string($url) && $url !== '') {
                $links[$network->value] = ['label' => $network->label(), 'url' => $url];
            }
        }

        return $links;
    }
}
