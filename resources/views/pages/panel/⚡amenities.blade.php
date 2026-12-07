<?php

use App\Actions\Amenities\DeleteAmenity;
use App\Actions\Amenities\MoveAmenity;
use App\Actions\Amenities\SaveAmenity;
use App\Actions\Amenities\SetAmenityActive;
use App\Enums\AmenityIcon;
use App\Models\Amenity;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * The amenities catalog (administrators only): name, icon from a curated
 * list of Lucide icons, order and active or not. One used by a project is
 * never deleted, only deactivated: it stays in the projects that have it
 * and is no longer offered for others.
 */
new #[Title('Amenities')] class extends Component
{
    /** Null while creating. */
    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $icon = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Amenity::class);
    }

    public function startCreating(): void
    {
        $this->authorize('create', Amenity::class);

        $this->reset('editingId', 'name', 'icon');
        $this->resetErrorBag();
        Flux::modal('amenity-form')->show();
    }

    public function startEditing(int $amenityId): void
    {
        $amenity = $this->find($amenityId);
        $this->authorize('update', $amenity);

        $this->editingId = $amenity->id;
        $this->name = $amenity->name;
        $this->icon = $amenity->icon->value;
        $this->resetErrorBag();
        Flux::modal('amenity-form')->show();
    }

    public function save(SaveAmenity $saveAmenity): void
    {
        $amenity = $this->editingId === null ? null : $this->find($this->editingId);
        $this->authorize($amenity === null ? 'create' : 'update', $amenity ?? Amenity::class);

        $saveAmenity->handle($amenity, ['name' => $this->name, 'icon' => $this->icon]);

        $this->reset('editingId', 'name', 'icon');
        unset($this->amenities);
        Flux::modal('amenity-form')->close();
        Flux::toast(variant: 'success', text: __('Amenity saved.'));
    }

    public function setActive(int $amenityId, bool $active, SetAmenityActive $setAmenityActive): void
    {
        $amenity = $this->find($amenityId);
        $this->authorize('update', $amenity);

        $setAmenityActive->handle($amenity, $active);
        unset($this->amenities);
        Flux::toast(variant: 'success', text: $active ? __('Amenity activated.') : __('Amenity deactivated: projects that have it keep it.'));
    }

    /**
     * Called by wire:sort with the amenity and its new zero-based position.
     */
    public function move(int $amenityId, int $position, MoveAmenity $moveAmenity): void
    {
        $amenity = $this->find($amenityId);
        $this->authorize('update', $amenity);

        $moveAmenity->handle($amenity, $position);
        unset($this->amenities);
    }

    public function delete(int $amenityId, DeleteAmenity $deleteAmenity): void
    {
        $amenity = $this->find($amenityId);
        $this->authorize('delete', $amenity);

        $deleteAmenity->handle($amenity);
        unset($this->amenities);
        Flux::toast(variant: 'success', text: __('Amenity deleted.'));
    }

    /**
     * @return Collection<int, Amenity>
     */
    #[Computed]
    public function amenities(): Collection
    {
        return Amenity::query()->withCount('projects')->orderBy('sort_order')->orderBy('id')->get();
    }

    private function find(int $amenityId): Amenity
    {
        return Amenity::query()->findOrFail($amenityId);
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Amenities') }}</flux:heading>
            <flux:subheading>{{ __('The catalog projects choose from. Drag to change the order. An amenity in use is deactivated, not deleted.') }}</flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="startCreating" data-test="new-amenity-button">{{ __('New amenity') }}</flux:button>
    </div>

    @error('amenity')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @enderror

    <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" wire:sort="move" data-test="amenities-list">
        @forelse ($this->amenities as $amenity)
            <li wire:key="amenity-{{ $amenity->id }}" wire:sort:item="{{ $amenity->id }}" class="flex flex-wrap items-center gap-3 px-4 py-3">
                <flux:icon icon="bars-2" variant="micro" class="cursor-grab text-zinc-400" />
                <flux:icon :icon="$amenity->icon->value" class="text-zinc-600 dark:text-zinc-300" />
                <div class="min-w-0 flex-1">
                    <flux:heading>{{ $amenity->name }}</flux:heading>
                    <flux:text size="sm">{{ trans_choice('{0} No project uses it|{1} One project uses it|[2,*] :count projects use it', $amenity->projects_count) }}</flux:text>
                </div>

                @if ($amenity->is_active)
                    <flux:badge size="sm" color="green">{{ __('Active amenity') }}</flux:badge>
                @else
                    <flux:badge size="sm" color="zinc">{{ __('Inactive amenity') }}</flux:badge>
                @endif

                <div class="flex gap-1" wire:sort:ignore>
                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="startEditing({{ $amenity->id }})" :aria-label="__('Edit')" />
                    @if ($amenity->is_active)
                        <flux:button size="sm" variant="ghost" wire:click="setActive({{ $amenity->id }}, false)" data-test="deactivate-amenity-{{ $amenity->id }}">{{ __('Deactivate') }}</flux:button>
                    @else
                        <flux:button size="sm" variant="ghost" wire:click="setActive({{ $amenity->id }}, true)" data-test="activate-amenity-{{ $amenity->id }}">{{ __('Activate') }}</flux:button>
                    @endif
                    @if ($amenity->projects_count === 0)
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="trash"
                            wire:click="delete({{ $amenity->id }})"
                            wire:confirm="{{ __('Delete the amenity :name?', ['name' => $amenity->name]) }}"
                            :aria-label="__('Delete')"
                            data-test="delete-amenity-{{ $amenity->id }}"
                        />
                    @endif
                </div>
            </li>
        @empty
            <li class="px-4 py-3"><flux:text>{{ __('No amenities yet.') }}</flux:text></li>
        @endforelse
    </ul>

    <flux:modal name="amenity-form" class="md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId === null ? __('New amenity') : __('Edit amenity') }}</flux:heading>

            <flux:input wire:model="name" :label="__('Name')" maxlength="60" required />

            <flux:field>
                <flux:label>{{ __('Icon') }}</flux:label>
                <div class="grid grid-cols-3 gap-2 sm:grid-cols-4" role="radiogroup" data-test="icon-choices">
                    @foreach (AmenityIcon::cases() as $choice)
                        <label
                            wire:key="icon-{{ $choice->value }}"
                            class="flex cursor-pointer flex-col items-center gap-1 rounded-lg border border-zinc-200 p-2 text-zinc-600 has-[:checked]:border-zinc-800 has-[:checked]:bg-zinc-100 has-[:checked]:text-zinc-900 has-[:focus-visible]:ring-2 dark:border-zinc-700 dark:text-zinc-300 dark:has-[:checked]:border-white dark:has-[:checked]:bg-zinc-700 dark:has-[:checked]:text-white"
                        >
                            <input type="radio" wire:model="icon" value="{{ $choice->value }}" class="sr-only" />
                            <flux:icon :icon="$choice->value" />
                            <span class="text-center text-xs">{{ $choice->label() }}</span>
                        </label>
                    @endforeach
                </div>
                <flux:error name="icon" />
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="save-amenity-button">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
