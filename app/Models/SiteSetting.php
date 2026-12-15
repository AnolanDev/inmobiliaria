<?php

namespace App\Models;

use App\Enums\SocialNetwork;
use App\Support\WhatsAppLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * The public site's settings: a single row (id 1). The trade name, the logo
 * and the cover texts are loaded here by an administrator and never go into
 * the repository; while they are empty, neutral values are shown.
 *
 * Read with SiteSetting::current(), once per request.
 *
 * @property int $id always 1
 * @property string|null $trade_name
 * @property string|null $logo_path WebP on the media disk
 * @property int|null $logo_width
 * @property int|null $logo_height
 * @property string|null $dark_logo_path WebP for dark backgrounds (the footer)
 * @property int|null $dark_logo_width
 * @property int|null $dark_logo_height
 * @property string|null $icon_token random prefix of the favicon PNGs
 * @property bool $icon_is_custom the icons come from an uploaded icon, not from the logo
 * @property string|null $hero_title
 * @property string|null $hero_highlight part of hero_title shown in the accent color
 * @property string|null $hero_subtitle
 * @property string|null $whatsapp_number +57 and a ten-digit mobile
 * @property string|null $public_phone +57 and ten digits, mobile or landline: "Llamar" on the contact page and in the footer (CHECK)
 * @property string|null $public_email lowercase: "Correo" on the contact page and in the footer
 * @property string|null $office_address one line of plain text, up to 200 characters
 * @property string|null $opening_hours plain text, up to 200 characters, with its line breaks
 * @property string|null $contact_email internal: where notices go, never shown on the site
 * @property string|null $facebook_url the company's networks, as icons in the footer (https, CHECK)
 * @property string|null $instagram_url
 * @property string|null $tiktok_url
 * @property string|null $linkedin_url
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $updatedBy
 */
class SiteSetting extends Model
{
    public const ID = 1;

    /**
     * The company's social networks and their columns, in the order of the
     * footer. YouTube and X are networks too (SocialNetwork), each one
     * column away.
     */
    public const SOCIAL_COLUMNS = [
        'facebook' => 'facebook_url',
        'instagram' => 'instagram_url',
        'tiktok' => 'tiktok_url',
        'linkedin' => 'linkedin_url',
    ];

    /** Where the request keeps the settings once read. */
    private const REQUEST_KEY = 'site_settings';

    public $incrementing = false;

    /**
     * The general email is internal: never serialized, so it cannot reach a
     * public page through toArray() or toJson().
     *
     * @var list<string>
     */
    protected $hidden = ['contact_email'];

    protected $keyType = 'int';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'icon_is_custom' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'icon_is_custom' => 'boolean',
        ];
    }

    /**
     * The settings, read once per request. The migration creates the row,
     * so it is always there once the database is migrated; the neutral
     * values of an unsaved instance only cover a row deleted by hand.
     */
    public static function current(): self
    {
        $attributes = request()->attributes;
        $settings = $attributes->get(self::REQUEST_KEY);

        if (! $settings instanceof self) {
            $settings = self::query()->find(self::ID) ?? (new self)->forceFill(['id' => self::ID]);
            $attributes->set(self::REQUEST_KEY, $settings);
        }

        return $settings;
    }

    /**
     * After a change in this same request, the next current() reads again.
     */
    public static function forgetCurrent(): void
    {
        request()->attributes->remove(self::REQUEST_KEY);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * The trade name, or the application's neutral name while none is loaded.
     */
    public function tradeName(): string
    {
        return filled($this->trade_name) ? (string) $this->trade_name : config()->string('app.name');
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : Storage::disk(config()->string('media.disk'))->url($this->logo_path);
    }

    /**
     * The logo for dark backgrounds (the footer), or null: then the footer
     * shows the trade name in white text.
     */
    public function darkLogoUrl(): ?string
    {
        return $this->dark_logo_path === null ? null : Storage::disk(config()->string('media.disk'))->url($this->dark_logo_path);
    }

    /**
     * Where the favicon PNG of a size is stored, for a token.
     */
    public static function iconPath(string $token, int $size): string
    {
        return 'site/icons/'.$token.'-'.$size.'.png';
    }

    /**
     * The favicon PNG of a size (one of media.icons.sizes), or null while
     * there is neither a logo nor an icon.
     */
    public function iconUrl(int $size): ?string
    {
        return $this->icon_token === null ? null : Storage::disk(config()->string('media.disk'))->url(self::iconPath($this->icon_token, $size));
    }

    /**
     * The cover title split around its highlighted part: [before, highlight,
     * after]. The generic title while none is loaded.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public function heroTitleParts(): array
    {
        if (blank($this->hero_title)) {
            return [__('Find your').' ', __('ideal lot'), ''];
        }

        $title = (string) $this->hero_title;
        $highlight = (string) $this->hero_highlight;
        $position = $highlight === '' ? false : mb_strpos($title, $highlight);

        if ($position === false) {
            return [$title, '', ''];
        }

        return [
            mb_substr($title, 0, $position),
            $highlight,
            mb_substr($title, $position + mb_strlen($highlight)),
        ];
    }

    public function heroSubtitle(): string
    {
        return filled($this->hero_subtitle)
            ? (string) $this->hero_subtitle
            : __('Lots and homes with direct financing and no interest. Find yours by zone, place, price or amenity.');
    }

    /**
     * The company's networks that have an address, in the order of
     * SocialNetwork.
     *
     * @return array<string, array{label: string, url: string}> network value => label and URL
     */
    public function socialLinks(): array
    {
        $links = [];

        foreach (SocialNetwork::cases() as $network) {
            $column = self::SOCIAL_COLUMNS[$network->value] ?? null;
            $url = $column === null ? null : $this->getAttribute($column);

            if (is_string($url) && $url !== '') {
                $links[$network->value] = ['label' => $network->label(), 'url' => $url];
            }
        }

        return $links;
    }

    /**
     * Whether the contact page has something to show besides the visit
     * form: a channel (WhatsApp, phone, email), the address, the opening
     * hours or a social network. The internal email does not count.
     */
    public function hasPublicContact(): bool
    {
        return $this->whatsapp_number !== null
            || $this->public_phone !== null
            || $this->public_email !== null
            || $this->office_address !== null
            || $this->opening_hours !== null
            || $this->socialLinks() !== [];
    }

    /**
     * A chat with the general WhatsApp number, or null while there is none.
     */
    public function whatsappLink(string $message): ?string
    {
        return $this->whatsapp_number === null ? null : WhatsAppLink::to($this->whatsapp_number, $message);
    }
}
