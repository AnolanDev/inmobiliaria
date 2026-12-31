<?php

namespace App\Models;

use App\Support\SafeMarkdown;
use Database\Factories\PrivacyPolicyFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The privacy policy (Ley 1581), by versions. A draft is edited, published
 * or deleted; a published version never changes (triggers): a new text is a
 * new version. The current one is the latest published. The body is
 * Markdown, shown only with bodyHtml().
 *
 * @property int $id
 * @property int $version
 * @property string $body
 * @property Carbon|null $published_at
 * @property int $created_by
 * @property int|null $published_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PrivacyPolicy extends Model
{
    /** @use HasFactory<PrivacyPolicyFactory> */
    use HasFactory;

    private const REQUEST_KEY = 'privacy_policy.current';

    /**
     * Written only through the actions in App\Actions\PrivacyPolicies.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * The version in force (the latest published) or null, read once per
     * request: the footer asks on every public page.
     */
    public static function current(): ?self
    {
        $attributes = request()->attributes;

        if (! $attributes->has(self::REQUEST_KEY)) {
            $attributes->set(self::REQUEST_KEY, self::query()->published()->orderByDesc('version')->first());
        }

        $current = $attributes->get(self::REQUEST_KEY);

        return $current instanceof self ? $current : null;
    }

    /**
     * After a publication in this same request, the next current() reads again.
     */
    public static function forgetCurrent(): void
    {
        request()->attributes->remove(self::REQUEST_KEY);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function bodyHtml(): string
    {
        return SafeMarkdown::toHtml($this->body);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * @param  Builder<PrivacyPolicy>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /**
     * @param  Builder<PrivacyPolicy>  $query
     */
    #[Scope]
    protected function draft(Builder $query): void
    {
        $query->whereNull('published_at');
    }
}
