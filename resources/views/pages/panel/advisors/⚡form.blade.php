<?php

use App\Actions\Advisors\RemoveAdvisorPhoto;
use App\Actions\Advisors\SaveAdvisor;
use App\Actions\Advisors\SetAdvisorPhoto;
use App\Enums\SocialNetwork;
use App\Models\Advisor;
use App\Models\User;
use App\Support\ColombianPhone;
use App\Support\Format;
use App\Support\UploadLimit;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * Create and edit an advisor profile (administrators and editors). Contact
 * data is personal (Ley 1581): the profile is public only with the
 * advisor's authorization confirmed. The photo is uploaded once the profile
 * exists, in its own request.
 */
new class extends Component {
    use WithFileUploads;

    /** Null while creating. Livewire keeps model properties tamper-proof. */
    public ?Advisor $advisor = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $whatsapp = '';

    /** @var array<string, string> network value => URL */
    public array $social_links = [];

    public string $sort_order = '0';

    public string $user_id = '';

    public bool $is_public = false;

    public bool $public_authorization = false;

    public ?TemporaryUploadedFile $photo = null;

    public function mount(?Advisor $advisor = null): void
    {
        foreach (SocialNetwork::cases() as $network) {
            $this->social_links[$network->value] = '';
        }

        if ($advisor === null) {
            $this->authorize('create', Advisor::class);

            return;
        }

        $this->authorize('update', $advisor);
        $this->advisor = $advisor;
        $this->name = $advisor->name;
        $this->email = (string) $advisor->email;
        $this->phone = $advisor->phone === null ? '' : ColombianPhone::format($advisor->phone);
        $this->whatsapp = $advisor->whatsapp === null ? '' : ColombianPhone::format($advisor->whatsapp);
        $this->sort_order = (string) $advisor->sort_order;
        $this->user_id = (string) $advisor->user_id;
        $this->is_public = $advisor->is_public;
        $this->public_authorization = $advisor->is_public;

        foreach ($advisor->social_links ?? [] as $network => $url) {
            $this->social_links[$network] = $url;
        }
    }

    /**
     * Unchecking "public" also clears the authorization: making the profile
     * public again asks for it again.
     */
    public function updatedIsPublic(): void
    {
        if (! $this->is_public) {
            $this->public_authorization = false;
        }
    }

    public function save(SaveAdvisor $saveAdvisor): void
    {
        if ($this->advisor === null) {
            $this->authorize('create', Advisor::class);
        } else {
            $this->authorize('update', $this->advisor);
        }

        $advisor = $saveAdvisor->handle($this->advisor, [
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'social_links' => $this->social_links,
            'sort_order' => $this->sort_order,
            'user_id' => $this->user_id,
            'is_public' => $this->is_public,
            'public_authorization' => $this->public_authorization,
        ]);

        if ($this->advisor === null) {
            session()->flash('status', __('Advisor saved. You can now add their photo.'));
            $this->redirectRoute('advisors.edit', ['advisor' => $advisor], navigate: true);

            return;
        }

        $this->mount($advisor);
        Flux::toast(variant: 'success', text: __('Advisor saved.'));
    }

    /**
     * Saves the uploaded portrait. Called by the browser once the file is up.
     *
     * @return array{saved: bool, message: string|null}
     */
    public function savePhoto(SetAdvisorPhoto $setAdvisorPhoto): array
    {
        abort_if($this->advisor === null, 404);
        $this->authorize('update', $this->advisor);

        $photo = $this->photo;
        $this->photo = null;

        if ($photo === null) {
            return ['saved' => false, 'message' => __('The photo could not be uploaded. Try again.')];
        }

        try {
            $setAdvisorPhoto->handle($this->advisor, $photo);
        } catch (ValidationException $exception) {
            return ['saved' => false, 'message' => $exception->validator->errors()->first()];
        } finally {
            $photo->delete();
        }

        return ['saved' => true, 'message' => null];
    }

    public function removePhoto(RemoveAdvisorPhoto $removeAdvisorPhoto): void
    {
        abort_if($this->advisor === null, 404);
        $this->authorize('update', $this->advisor);

        $removeAdvisorPhoto->handle($this->advisor);
        Flux::toast(variant: 'success', text: __('Photo removed.'));
    }

    /**
     * Panel accounts that may be linked: those without a profile, plus the
     * current one.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::query()
            ->where(fn ($query) => $query
                ->whereDoesntHave('advisor')
                ->when($this->advisor?->user_id !== null, fn ($query) => $query->orWhereKey($this->advisor?->user_id)))
            ->orderBy('name')
            ->get();
    }

    public function maxPhotoKilobytes(): int
    {
        return app(UploadLimit::class)->kilobytes(config()->integer('media.photos.max_kilobytes'));
    }

    public function render(): View
    {
        return $this->view()->title($this->advisor === null ? __('New advisor') : __('Edit advisor'));
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <flux:heading size="xl" level="1">{{ $advisor === null ? __('New advisor') : __('Edit advisor') }}</flux:heading>

    @if ($advisor !== null)
        @php($maxKilobytes = $this->maxPhotoKilobytes())

        <div class="flex flex-wrap items-center gap-4" data-test="advisor-photo">
            @if ($advisor->photoUrl())
                <img src="{{ $advisor->photoUrl() }}" alt="{{ $advisor->name }}" class="size-24 rounded-full object-cover" />
            @else
                <flux:avatar size="xl" :name="$advisor->name" />
            @endif

            <div
                x-data="sequentialUpload({
                    property: 'photo',
                    action: 'savePhoto',
                    maxBytes: {{ $maxKilobytes * 1024 }},
                    messages: {
                        progress: @js(__(':saved of :total ready')),
                        tooLarge: @js(__('The photo weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)])),
                        uploadFailed: @js(__('The photo could not be uploaded. Try again.')),
                    },
                })"
                class="space-y-2"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" icon="photo" x-on:click="$refs.input.click()" x-bind:disabled="busy">
                        {{ $advisor->photo_path === null ? __('Add photo') : __('Change photo') }}
                    </flux:button>
                    <input type="file" x-ref="input" class="hidden" accept="image/jpeg,image/png,image/webp" x-on:change="upload($event.target.files)" />
                    @if ($advisor->photo_path !== null)
                        <flux:button size="sm" variant="ghost" wire:click="removePhoto">{{ __('Remove photo') }}</flux:button>
                    @endif
                    <flux:text size="sm" x-show="busy" x-cloak x-text="percent + ' %'"></flux:text>
                </div>
                <flux:text size="sm">{{ __('JPG, PNG or WebP, up to :max. It is cropped square, without location data.', ['max' => UploadLimit::label($maxKilobytes)]) }}</flux:text>
                <template x-for="failure in failures" :key="failure.name">
                    <flux:text size="sm" class="text-red-600 dark:text-red-400" x-text="failure.message"></flux:text>
                </template>
            </div>
        </div>
    @else
        <flux:text>{{ __('Save the profile first; then you can add the photo.') }}</flux:text>
    @endif

    <form wire:submit="save" class="space-y-10">
        <div class="space-y-6">
            <flux:input wire:model="name" :label="__('Name')" required maxlength="150" />

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="phone" :label="__('Phone')" :description:trailing="__('Mobile or landline, 10 digits.')" inputmode="tel" placeholder="300 123 4567" />
                <flux:input wire:model="whatsapp" :label="__('WhatsApp')" :description:trailing="__('Mobile, 10 digits.')" inputmode="tel" placeholder="300 123 4567" />
            </div>

            <flux:input wire:model="email" type="email" :label="__('Email')" />

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="sort_order" type="number" min="0" max="9999" :label="__('Order on the site')" :description:trailing="__('Lower numbers appear first.')" />

                <flux:select wire:model="user_id" :label="__('Panel account')" :description:trailing="__('Optional: the account this advisor uses to log in.')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->users as $user)
                        <flux:select.option :value="$user->id" wire:key="user-{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="space-y-6">
            <flux:heading size="lg">{{ __('Social networks') }}</flux:heading>

            <div class="grid gap-6 sm:grid-cols-2">
                @foreach (SocialNetwork::cases() as $network)
                    <flux:input
                        wire:model="social_links.{{ $network->value }}"
                        wire:key="social-{{ $network->value }}"
                        type="url"
                        :label="$network->label()"
                        placeholder="https://"
                    />
                @endforeach
            </div>
        </div>

        <div class="space-y-4" data-test="public-profile">
            <flux:heading size="lg">{{ __('Public site') }}</flux:heading>
            <flux:text>{{ __('Phone, WhatsApp, email and social networks are personal data. They appear on the public site only if the profile is public, and it can only be public with the advisor\'s authorization.') }}</flux:text>

            <flux:checkbox wire:model.live="is_public" :label="__('Show this advisor on the public site')" />

            @if ($is_public)
                <flux:checkbox
                    wire:model="public_authorization"
                    :label="__('The advisor authorized publishing their contact data on the site')"
                    data-test="public-authorization"
                />
            @endif

            @if ($advisor?->public_authorized_at)
                <flux:text size="sm">{{ __('Last authorization recorded: :date.', ['date' => Format::dateTime($advisor->public_authorized_at)]) }}</flux:text>
            @endif
        </div>

        <div class="flex gap-2">
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            <flux:button :href="route('advisors.index')" wire:navigate variant="ghost">{{ __('Back to advisors') }}</flux:button>
        </div>
    </form>
</section>
