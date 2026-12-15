<?php

use App\Actions\Site\RemoveSiteDarkLogo;
use App\Actions\Site\RemoveSiteIcon;
use App\Actions\Site\RemoveSiteLogo;
use App\Actions\Site\SaveSiteSettings;
use App\Actions\Site\SetSiteDarkLogo;
use App\Actions\Site\SetSiteIcon;
use App\Actions\Site\SetSiteLogo;
use App\Models\SiteFigure;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\ColombianPhone;
use App\Support\UploadLimit;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * The public site's settings (administrators only): trade name, logo and
 * icon, logo for dark backgrounds, cover title and subtitle, general WhatsApp, the
 * public contact details (phone, email, office address and opening hours),
 * the email for notices (internal), the company's social networks (icons in the footer) and up to four trust
 * figures. Nothing of this goes into the repository; while a field is
 * empty the site shows its neutral value. Logo and icon are uploaded on
 * their own, as soon as they are chosen (PNG or WebP, never SVG).
 */
new #[Title('Website')] class extends Component
{
    use WithFileUploads;

    public string $tradeName = '';

    public string $heroTitle = '';

    public string $heroHighlight = '';

    public string $heroSubtitle = '';

    public string $whatsappNumber = '';

    public string $publicPhone = '';

    public string $publicEmail = '';

    public string $officeAddress = '';

    public string $openingHours = '';

    public string $contactEmail = '';

    public string $facebookUrl = '';

    public string $instagramUrl = '';

    public string $tiktokUrl = '';

    public string $linkedinUrl = '';

    /** @var list<array{key: string, value: string, label: string}> */
    public array $figures = [];

    public ?TemporaryUploadedFile $logo = null;

    public ?TemporaryUploadedFile $icon = null;

    public ?TemporaryUploadedFile $darkLogo = null;

    public function mount(): void
    {
        $this->authorize('update', SiteSetting::class);

        $this->load();
    }

    public function save(SaveSiteSettings $saveSiteSettings): void
    {
        $this->authorize('update', SiteSetting::class);

        // Rows left empty go now, so an error points at the row the form shows.
        $this->figures = array_values(array_filter(
            $this->figures,
            fn (array $figure): bool => trim($figure['value']) !== '' || trim($figure['label']) !== '',
        ));

        try {
            $saveSiteSettings->handle($this->actor(), [
                'trade_name' => $this->tradeName,
                'hero_title' => $this->heroTitle,
                'hero_highlight' => $this->heroHighlight,
                'hero_subtitle' => $this->heroSubtitle,
                'whatsapp_number' => $this->whatsappNumber,
                'public_phone' => $this->publicPhone,
                'public_email' => $this->publicEmail,
                'office_address' => $this->officeAddress,
                'opening_hours' => $this->openingHours,
                'contact_email' => $this->contactEmail,
                'facebook_url' => $this->facebookUrl,
                'instagram_url' => $this->instagramUrl,
                'tiktok_url' => $this->tiktokUrl,
                'linkedin_url' => $this->linkedinUrl,
                'figures' => array_map(fn (array $figure): array => ['value' => $figure['value'], 'label' => $figure['label']], $this->figures),
            ]);
        } catch (ValidationException $exception) {
            // The action names the fields as the table does; the form, in camel case.
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field): array => [Str::camel($field) => $messages])
                ->all());
        }

        $this->load();
        Flux::toast(variant: 'success', text: __('Website settings saved.'));
    }

    public function addFigure(): void
    {
        $this->authorize('update', SiteSetting::class);

        if (count($this->figures) < SiteFigure::MAX) {
            $this->figures[] = ['key' => Str::random(8), 'value' => '', 'label' => ''];
        }
    }

    public function removeFigure(string $key): void
    {
        $this->authorize('update', SiteSetting::class);

        $this->figures = array_values(array_filter($this->figures, fn (array $figure): bool => $figure['key'] !== $key));
    }

    /**
     * Called by wire:sort with the figure and its new zero-based position.
     * Only reorders the form: nothing is saved until save().
     */
    public function moveFigure(string $key, int $position): void
    {
        $this->authorize('update', SiteSetting::class);

        $moved = array_values(array_filter($this->figures, fn (array $figure): bool => $figure['key'] === $key));

        if ($moved === []) {
            return;
        }

        $rest = array_values(array_filter($this->figures, fn (array $figure): bool => $figure['key'] !== $key));
        array_splice($rest, max(0, min($position, count($rest))), 0, $moved);
        $this->figures = $rest;
    }

    /**
     * Saves the uploaded logo. Called by the browser once the file is up.
     *
     * @return array{saved: bool, message: string|null}
     */
    public function saveLogo(SetSiteLogo $setSiteLogo): array
    {
        $this->authorize('update', SiteSetting::class);

        return $this->storeUpload('logo', fn (TemporaryUploadedFile $file) => $setSiteLogo->handle($this->actor(), $file));
    }

    public function removeLogo(RemoveSiteLogo $removeSiteLogo): void
    {
        $this->authorize('update', SiteSetting::class);

        $removeSiteLogo->handle($this->actor());
        unset($this->settings);
        Flux::toast(variant: 'success', text: __('Logo removed.'));
    }

    /**
     * Saves the uploaded logo for dark backgrounds. Called by the browser once the file is up.
     *
     * @return array{saved: bool, message: string|null}
     */
    public function saveDarkLogo(SetSiteDarkLogo $setSiteDarkLogo): array
    {
        $this->authorize('update', SiteSetting::class);

        return $this->storeUpload('darkLogo', fn (TemporaryUploadedFile $file) => $setSiteDarkLogo->handle($this->actor(), $file));
    }

    public function removeDarkLogo(RemoveSiteDarkLogo $removeSiteDarkLogo): void
    {
        $this->authorize('update', SiteSetting::class);

        $removeSiteDarkLogo->handle($this->actor());
        unset($this->settings);
        Flux::toast(variant: 'success', text: __('Logo removed.'));
    }

    /**
     * Saves the uploaded icon. Called by the browser once the file is up.
     *
     * @return array{saved: bool, message: string|null}
     */
    public function saveIcon(SetSiteIcon $setSiteIcon): array
    {
        $this->authorize('update', SiteSetting::class);

        return $this->storeUpload('icon', fn (TemporaryUploadedFile $file) => $setSiteIcon->handle($this->actor(), $file));
    }

    public function removeIcon(RemoveSiteIcon $removeSiteIcon): void
    {
        $this->authorize('update', SiteSetting::class);

        $removeSiteIcon->handle($this->actor());
        unset($this->settings);
        Flux::toast(variant: 'success', text: __('Icon removed.'));
    }

    #[Computed]
    public function settings(): SiteSetting
    {
        return SiteSetting::query()->findOrFail(SiteSetting::ID);
    }

    #[Computed]
    public function maxImageKilobytes(): int
    {
        return app(UploadLimit::class)->kilobytes(config()->integer('media.logo.max_kilobytes'));
    }

    /**
     * @param  'logo'|'icon'|'darkLogo'  $property
     * @param  \Closure(TemporaryUploadedFile): void  $store
     * @return array{saved: bool, message: string|null}
     */
    private function storeUpload(string $property, \Closure $store): array
    {
        $file = $this->{$property};
        $this->{$property} = null;

        if (! $file instanceof TemporaryUploadedFile) {
            return ['saved' => false, 'message' => __('The image could not be uploaded. Try again.')];
        }

        try {
            $store($file);
        } catch (ValidationException $exception) {
            return ['saved' => false, 'message' => $exception->validator->errors()->first()];
        } finally {
            $file->delete();
        }

        unset($this->settings);

        return ['saved' => true, 'message' => null];
    }

    private function load(): void
    {
        unset($this->settings);
        $settings = $this->settings;

        $this->tradeName = (string) $settings->trade_name;
        $this->heroTitle = (string) $settings->hero_title;
        $this->heroHighlight = (string) $settings->hero_highlight;
        $this->heroSubtitle = (string) $settings->hero_subtitle;
        $this->whatsappNumber = $settings->whatsapp_number === null ? '' : ColombianPhone::format($settings->whatsapp_number);
        $this->publicPhone = $settings->public_phone === null ? '' : ColombianPhone::format($settings->public_phone);
        $this->publicEmail = (string) $settings->public_email;
        $this->officeAddress = (string) $settings->office_address;
        $this->openingHours = (string) $settings->opening_hours;
        $this->contactEmail = (string) $settings->contact_email;
        $this->facebookUrl = (string) $settings->facebook_url;
        $this->instagramUrl = (string) $settings->instagram_url;
        $this->tiktokUrl = (string) $settings->tiktok_url;
        $this->linkedinUrl = (string) $settings->linkedin_url;
        $this->figures = SiteFigure::query()->orderBy('sort_order')->get()
            ->map(fn (SiteFigure $figure): array => ['key' => Str::random(8), 'value' => $figure->value, 'label' => $figure->label])
            ->values()
            ->all();
        $this->resetErrorBag();
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div class="mx-auto max-w-3xl space-y-10">
    <div>
        <flux:heading size="xl" level="1">{{ __('Website') }}</flux:heading>
        <flux:text class="mt-2">{{ __('What the public site shows. While a field is empty, the site uses a neutral value.') }}</flux:text>
    </div>

    @php($settings = $this->settings)
    @php($maxKilobytes = $this->maxImageKilobytes)
    @php($uploadMessages = [
        'progress' => __(':saved of :total ready'),
        'tooLarge' => __('The image weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)]),
        'uploadFailed' => __('The image could not be uploaded. Try again.'),
    ])

    <section class="space-y-6" aria-labelledby="brand-heading">
        <flux:heading size="lg" id="brand-heading">{{ __('Brand') }}</flux:heading>

        <div class="flex flex-wrap items-center gap-4" data-test="site-logo">
            <div class="flex h-20 w-48 items-center justify-center rounded-lg border border-zinc-200 bg-white p-2 dark:border-zinc-700">
                @if ($settings->logoUrl() !== null)
                    <img src="{{ $settings->logoUrl() }}" alt="{{ __('Logo') }}" class="max-h-full max-w-full object-contain" />
                @else
                    <flux:text size="sm">{{ __('Neutral logo') }}</flux:text>
                @endif
            </div>

            <div x-data="sequentialUpload({ property: 'logo', action: 'saveLogo', maxBytes: {{ $maxKilobytes * 1024 }}, messages: @js($uploadMessages) })" class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" icon="photo" x-on:click="$refs.input.click()" x-bind:disabled="busy">
                        {{ $settings->logo_path === null ? __('Add logo') : __('Change logo') }}
                    </flux:button>
                    <input type="file" x-ref="input" class="hidden" accept="image/png,image/webp" x-on:change="upload($event.target.files)" />
                    @if ($settings->logo_path !== null)
                        <flux:button size="sm" variant="ghost" wire:click="removeLogo">{{ __('Remove logo') }}</flux:button>
                    @endif
                    <flux:text size="sm" x-show="busy" x-cloak x-text="percent + ' %'"></flux:text>
                </div>
                <flux:text size="sm">{{ __('PNG or WebP with a transparent background, up to :max. SVG files are not accepted.', ['max' => UploadLimit::label($maxKilobytes)]) }}</flux:text>
                <template x-for="failure in failures" :key="failure.name">
                    <flux:text size="sm" class="text-red-600 dark:text-red-400" x-text="failure.message"></flux:text>
                </template>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-4" data-test="site-dark-logo">
            <div class="flex h-20 w-48 items-center justify-center rounded-lg bg-zinc-900 p-2">
                @if ($settings->darkLogoUrl() !== null)
                    <img src="{{ $settings->darkLogoUrl() }}" alt="{{ __('Logo for dark backgrounds') }}" class="max-h-full max-w-full object-contain" />
                @else
                    <span class="text-sm font-bold text-white">{{ $settings->tradeName() }}</span>
                @endif
            </div>

            <div x-data="sequentialUpload({ property: 'darkLogo', action: 'saveDarkLogo', maxBytes: {{ $maxKilobytes * 1024 }}, messages: @js($uploadMessages) })" class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" icon="photo" x-on:click="$refs.input.click()" x-bind:disabled="busy">
                        {{ $settings->dark_logo_path === null ? __('Add logo for dark backgrounds') : __('Change logo for dark backgrounds') }}
                    </flux:button>
                    <input type="file" x-ref="input" class="hidden" accept="image/png,image/webp" x-on:change="upload($event.target.files)" />
                    @if ($settings->dark_logo_path !== null)
                        <flux:button size="sm" variant="ghost" wire:click="removeDarkLogo">{{ __('Remove logo for dark backgrounds') }}</flux:button>
                    @endif
                    <flux:text size="sm" x-show="busy" x-cloak x-text="percent + ' %'"></flux:text>
                </div>
                <flux:text size="sm">{{ __('Optional: a light version of the logo for the footer, PNG or WebP with a transparent background. Without it, the footer shows the trade name in white.') }}</flux:text>
                <template x-for="failure in failures" :key="failure.name">
                    <flux:text size="sm" class="text-red-600 dark:text-red-400" x-text="failure.message"></flux:text>
                </template>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-4" data-test="site-icon">
            <div class="flex size-20 items-center justify-center rounded-lg border border-zinc-200 bg-white p-2 dark:border-zinc-700">
                @if ($settings->iconUrl(192) !== null)
                    <img src="{{ $settings->iconUrl(192) }}" alt="{{ __('Icon') }}" class="size-16" />
                @else
                    <flux:text size="sm">{{ __('Neutral') }}</flux:text>
                @endif
            </div>

            <div x-data="sequentialUpload({ property: 'icon', action: 'saveIcon', maxBytes: {{ $maxKilobytes * 1024 }}, messages: @js($uploadMessages) })" class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" icon="photo" x-on:click="$refs.input.click()" x-bind:disabled="busy">
                        {{ $settings->icon_is_custom ? __('Change icon') : __('Add icon') }}
                    </flux:button>
                    <input type="file" x-ref="input" class="hidden" accept="image/png,image/webp" x-on:change="upload($event.target.files)" />
                    @if ($settings->icon_is_custom)
                        <flux:button size="sm" variant="ghost" wire:click="removeIcon">{{ __('Remove icon') }}</flux:button>
                    @endif
                    <flux:text size="sm" x-show="busy" x-cloak x-text="percent + ' %'"></flux:text>
                </div>
                <flux:text size="sm">{{ __('Optional: a square PNG or WebP for the browser tab and the phone home screen. Without it, the icon is made from the logo.') }}</flux:text>
                <template x-for="failure in failures" :key="failure.name">
                    <flux:text size="sm" class="text-red-600 dark:text-red-400" x-text="failure.message"></flux:text>
                </template>
            </div>
        </div>
    </section>

    <form wire:submit="save" class="space-y-10">
        <flux:input wire:model="tradeName" :label="__('Trade name')" :description="__('In the page titles, the header and the footer.')" maxlength="120" />

        <section class="space-y-6" aria-labelledby="cover-heading">
            <flux:heading size="lg" id="cover-heading">{{ __('Cover') }}</flux:heading>

            <flux:input wire:model.live.debounce.400ms="heroTitle" :label="__('Title')" :placeholder="__('Find your').' '.__('ideal lot')" maxlength="120" />
            <flux:input wire:model.live.debounce.400ms="heroHighlight" :label="__('Highlighted part')" :description="__('Copy it exactly as it appears in the title: it is shown in the accent color.')" maxlength="60" />
            <flux:textarea wire:model="heroSubtitle" :label="__('Subtitle')" rows="2" maxlength="240" />

            <flux:text data-test="cover-projects-note">
                {{ __('The cover shows the featured projects, chosen in') }}
                <flux:link :href="route('projects.arrange')" wire:navigate>{{ __('Order on the site') }}</flux:link>.
            </flux:text>

            @if (filled($heroTitle))
                @php($preview = (new SiteSetting)->forceFill(['hero_title' => $heroTitle, 'hero_highlight' => $heroHighlight === '' ? null : $heroHighlight])->heroTitleParts())
                <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" data-test="hero-preview">
                    <flux:text size="sm">{{ __('Preview') }}</flux:text>
                    <p class="mt-1 text-2xl font-black">{{ $preview[0] }}<span class="text-accent">{{ $preview[1] }}</span>{{ $preview[2] }}</p>
                </div>
            @endif
        </section>

        <section class="space-y-6" aria-labelledby="contact-heading">
            <flux:heading size="lg" id="contact-heading">{{ __('General contact') }}</flux:heading>

            <flux:input wire:model="whatsappNumber" :label="__('General WhatsApp')" :description="__('A mobile number. With it, the site shows the button “Write to us on WhatsApp”.')" inputmode="tel" />
            <flux:input wire:model="publicPhone" :label="__('Contact phone')" :description="__('A mobile or a landline. Shown on the site with the button “Call”.')" inputmode="tel" data-test="public-phone" />
            <flux:input wire:model="publicEmail" type="email" :label="__('Contact email')" :description="__('Shown on the site with the button “Email”. It can be different from the email for notices.')" maxlength="254" data-test="public-email" />
            <flux:input wire:model="officeAddress" :label="__('Office address')" :description="__('Shown on the site as text, in a single line, without a map.')" maxlength="200" data-test="office-address" />
            <flux:textarea wire:model="openingHours" :label="__('Opening hours')" :description="__('Shown on the site as text. Each line on its own, such as “Monday to Friday…” and “Saturdays…”.')" rows="2" maxlength="200" data-test="opening-hours" />
            <flux:input wire:model="contactEmail" type="email" :label="__('Email for notices (internal)')" :description="__('Where the site\'s notices arrive. It is never shown on the site.')" />

            <flux:text data-test="advisors-order-note">
                {{ __('The advisors page shows the public advisors in the order and with the featured ones chosen in') }}
                <flux:link :href="route('advisors.arrange')" wire:navigate>{{ __('Order of the advisors on the site') }}</flux:link>.
            </flux:text>
        </section>

        <section class="space-y-6" aria-labelledby="social-heading">
            <div>
                <flux:heading size="lg" id="social-heading">{{ __('Social networks') }}</flux:heading>
                <flux:text class="mt-1">{{ __('The company\'s pages, as icons in the footer of the site. Only the ones with an address are shown.') }}</flux:text>
            </div>

            <flux:input wire:model="facebookUrl" type="url" label="Facebook" placeholder="https://www.facebook.com/…" maxlength="255" data-test="facebook-url" />
            <flux:input wire:model="instagramUrl" type="url" label="Instagram" placeholder="https://www.instagram.com/…" maxlength="255" data-test="instagram-url" />
            <flux:input wire:model="tiktokUrl" type="url" label="TikTok" placeholder="https://www.tiktok.com/@…" maxlength="255" data-test="tiktok-url" />
            <flux:input wire:model="linkedinUrl" type="url" label="LinkedIn" placeholder="https://www.linkedin.com/company/…" maxlength="255" data-test="linkedin-url" />
        </section>

        <section class="space-y-4" aria-labelledby="figures-heading">
            <div>
                <flux:heading size="lg" id="figures-heading">{{ __('Trust figures') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Up to :max, such as “+300” and “families with their lot”. Without figures, the band is not shown.', ['max' => SiteFigure::MAX]) }}</flux:text>
            </div>

            @if ($figures !== [])
                <ul class="space-y-3" wire:sort="moveFigure" data-test="site-figures">
                    @foreach ($figures as $index => $figure)
                        <li wire:key="figure-{{ $figure['key'] }}" wire:sort:item="{{ $figure['key'] }}" class="flex items-start gap-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            <flux:icon icon="bars-2" variant="micro" class="mt-3 cursor-grab text-zinc-400" />
                            <div class="grid flex-1 gap-3 sm:grid-cols-[10rem_minmax(0,1fr)]" wire:sort:ignore>
                                <flux:input wire:model="figures.{{ $index }}.value" :label="__('Value')" maxlength="20" />
                                <flux:input wire:model="figures.{{ $index }}.label" :label="__('Text')" maxlength="80" />
                            </div>
                            <div wire:sort:ignore class="mt-6">
                                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeFigure('{{ $figure['key'] }}')" :aria-label="__('Remove')" />
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            @error('figures')
                <flux:text class="text-red-600 dark:text-red-400">{{ $message }}</flux:text>
            @enderror

            @if (count($figures) < SiteFigure::MAX)
                <flux:button size="sm" icon="plus" wire:click="addFigure" data-test="add-figure-button">{{ __('Add figure') }}</flux:button>
            @endif
        </section>

        <div class="flex justify-end">
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </div>
    </form>
</div>
