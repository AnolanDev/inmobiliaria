<?php

use App\Actions\Advisors\MoveAdvisor;
use App\Actions\Advisors\SetAdvisorFeatured;
use App\Models\Advisor;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * "Orden en el sitio" of the advisors (administrators only): every advisor,
 * private ones too, in the manual order of the advisors page, moved by
 * dragging or with "Subir" and "Bajar" (both with MoveAdvisor); and the
 * "Destacado" mark of that page, at most Advisor::MAX_FEATURED
 * (SetAdvisorFeatured). A featured private advisor takes a slot but never
 * shows on the site. Every drop, click or check saves at once, and checks
 * the administrator again. The order of each project is another one, set
 * on the project ("Elegir asesores").
 */
new #[Title('Order of the advisors on the site')] class extends Component
{
    /**
     * The "Destacado" checkboxes, as stored: advisor id => featured.
     *
     * @var array<int, bool>
     */
    public array $featured = [];

    /** The last move, for screen readers. */
    public string $announcement = '';

    public function mount(): void
    {
        $this->authorize('arrange', Advisor::class);

        $this->syncFeatured();
    }

    /**
     * Called by wire:sort with the advisor and its new zero-based position.
     */
    public function move(int $advisorId, int $position, MoveAdvisor $moveAdvisor): void
    {
        $advisor = $this->arrangeable($advisorId);

        $moveAdvisor->handle($advisor, $position);
        $this->announceMove($advisor);
    }

    public function moveUp(int $advisorId, MoveAdvisor $moveAdvisor): void
    {
        $advisor = $this->arrangeable($advisorId);

        $moveAdvisor->step($advisor, -1);
        $this->announceMove($advisor);
        $this->keepFocus($advisor, 'up', 'down');
    }

    public function moveDown(int $advisorId, MoveAdvisor $moveAdvisor): void
    {
        $advisor = $this->arrangeable($advisorId);

        $moveAdvisor->step($advisor, 1);
        $this->announceMove($advisor);
        $this->keepFocus($advisor, 'down', 'up');
    }

    /**
     * A "Destacado" checkbox changed. On a refusal (no free slot), the
     * checkboxes go back to what is stored.
     */
    public function updatedFeatured(mixed $value, int|string $advisorId): void
    {
        $advisor = $this->arrangeable((int) $advisorId);

        try {
            app(SetAdvisorFeatured::class)->handle($advisor, (bool) $value);
        } finally {
            unset($this->advisors);
            $this->syncFeatured();
        }
    }

    /**
     * @return Collection<int, Advisor>
     */
    #[Computed]
    public function advisors(): Collection
    {
        return Advisor::query()->inSiteOrder()->get(['id', 'name', 'photo_path', 'is_public', 'sort_order', 'featured_slot']);
    }

    private function arrangeable(int $advisorId): Advisor
    {
        $this->authorize('arrange', Advisor::class);

        return Advisor::query()->findOrFail($advisorId);
    }

    private function syncFeatured(): void
    {
        $this->featured = $this->advisors->mapWithKeys(fn (Advisor $advisor): array => [$advisor->id => $advisor->featured_slot !== null])->all();
    }

    private function announceMove(Advisor $advisor): void
    {
        unset($this->advisors);
        $position = $this->advisors->search(fn (Advisor $listed): bool => $listed->id === $advisor->id);

        $this->announcement = __(':name: position :position of :total.', [
            'name' => $advisor->name,
            'position' => $position === false ? '' : $position + 1,
            'total' => $this->advisors->count(),
        ]);
    }

    /**
     * After the list is drawn again, the focus goes back to the moved row:
     * to the same button, or to the other one when that is gone (the first
     * row has no "up", the last no "down").
     */
    private function keepFocus(Advisor $advisor, string $button, string $otherButton): void
    {
        $this->js("setTimeout(() => (document.getElementById('move-{$button}-{$advisor->id}') ?? document.getElementById('move-{$otherButton}-{$advisor->id}'))?.focus())");
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Order of the advisors on the site') }}</flux:heading>
        <flux:subheading>{{ __('The order of the advisors on the advisors page, and the featured ones that go first with a larger card. Drag an advisor or use its buttons: every change is saved at once. Each project keeps its own order of advisors.') }}</flux:subheading>
    </div>

    <flux:text data-test="featured-count">{{ __(':count of :max featured', ['count' => count(array_filter($featured)), 'max' => Advisor::MAX_FEATURED]) }}</flux:text>

    @error('featured')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" data-test="featured-error" />
    @enderror

    <p class="sr-only" aria-live="polite" data-test="arrange-announcement">{{ $announcement }}</p>

    <ol class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" wire:sort="move" data-test="arrange-list">
        @forelse ($this->advisors as $advisor)
            <li wire:key="arrange-{{ $advisor->id }}" wire:sort:item="{{ $advisor->id }}" class="flex flex-wrap items-center gap-3 px-4 py-3" data-test="arrange-row">
                <flux:icon icon="bars-2" variant="micro" class="cursor-grab text-zinc-400" />

                @if ($advisor->photoUrl() !== null)
                    <img src="{{ $advisor->photoUrl() }}" alt="" class="size-8 rounded-full object-cover object-top" />
                @else
                    <flux:avatar size="sm" :name="$advisor->name" />
                @endif

                <div class="min-w-0 flex-1">
                    <flux:heading>{{ $advisor->name }}</flux:heading>
                    @if (! $advisor->is_public && $advisor->featured_slot !== null)
                        <flux:text size="sm" data-test="featured-private-{{ $advisor->id }}">{{ __('Private: not shown on the site.') }}</flux:text>
                    @endif
                </div>

                @if ($advisor->is_public)
                    <flux:badge size="sm" color="green">{{ __('Public') }}</flux:badge>
                @else
                    <flux:badge size="sm" color="zinc">{{ __('Not public') }}</flux:badge>
                @endif

                <div class="flex items-center gap-1" wire:sort:ignore>
                    <flux:checkbox
                        wire:model.live="featured.{{ $advisor->id }}"
                        :label="__('Featured')"
                        :aria-label="__('Featured: :name', ['name' => $advisor->name])"
                        data-test="featured-{{ $advisor->id }}"
                    />

                    @unless ($loop->first)
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="chevron-up"
                            id="move-up-{{ $advisor->id }}"
                            wire:click="moveUp({{ $advisor->id }})"
                            :aria-label="__('Move :name up', ['name' => $advisor->name])"
                            data-test="move-up-{{ $advisor->id }}"
                        />
                    @endunless
                    @unless ($loop->last)
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="chevron-down"
                            id="move-down-{{ $advisor->id }}"
                            wire:click="moveDown({{ $advisor->id }})"
                            :aria-label="__('Move :name down', ['name' => $advisor->name])"
                            data-test="move-down-{{ $advisor->id }}"
                        />
                    @endunless
                </div>
            </li>
        @empty
            <li class="px-4 py-3"><flux:text>{{ __('No advisors yet.') }}</flux:text></li>
        @endforelse
    </ol>
</section>
