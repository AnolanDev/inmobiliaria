<?php

use App\Actions\Projects\SetProjectAmenities;
use App\Enums\AmenityStatus;
use App\Models\Amenity;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * A project's amenities, in its own order and each with its status (ready,
 * under construction, planned). Administrators and editors choose them;
 * everyone else only sees them. Only active amenities are offered; one the
 * project already has stays even if it was deactivated since.
 */
new class extends Component
{
    #[Locked]
    public Project $project;

    /** @var list<array{amenity_id: int, status: string}> the choice being edited, in order */
    public array $choices = [];

    public string $amenityToAdd = '';

    public function startEditing(): void
    {
        $this->authorize('update', $this->project);

        $this->choices = $this->project->amenities
            ->map(fn (Amenity $amenity): array => ['amenity_id' => $amenity->id, 'status' => $amenity->pivot?->status->value ?? AmenityStatus::Ready->value])
            ->values()
            ->all();
        $this->amenityToAdd = '';
        $this->resetErrorBag();
        Flux::modal('project-amenities')->show();
    }

    public function addChoice(): void
    {
        $this->authorize('update', $this->project);

        $id = (int) $this->amenityToAdd;

        if ($id > 0 && ! in_array($id, array_column($this->choices, 'amenity_id'), true)) {
            $this->choices[] = ['amenity_id' => $id, 'status' => AmenityStatus::Ready->value];
        }

        $this->amenityToAdd = '';
    }

    public function removeChoice(int $amenityId): void
    {
        $this->authorize('update', $this->project);

        $this->choices = array_values(array_filter($this->choices, fn (array $choice): bool => $choice['amenity_id'] !== $amenityId));
    }

    /**
     * Called by wire:sort with the amenity and its new zero-based position.
     * Only reorders the choice being edited: nothing is saved until save().
     */
    public function moveChoice(int $amenityId, int $position): void
    {
        $this->authorize('update', $this->project);

        $moved = array_values(array_filter($this->choices, fn (array $choice): bool => $choice['amenity_id'] === $amenityId));
        $rest = array_values(array_filter($this->choices, fn (array $choice): bool => $choice['amenity_id'] !== $amenityId));

        if ($moved !== []) {
            array_splice($rest, max(0, min($position, count($rest))), 0, $moved);
            $this->choices = $rest;
        }
    }

    public function save(SetProjectAmenities $setProjectAmenities): void
    {
        $this->authorize('update', $this->project);

        $setProjectAmenities->handle($this->project, $this->choices);

        Flux::modal('project-amenities')->close();
        Flux::toast(variant: 'success', text: __('Amenities saved.'));
    }

    /**
     * Every amenity that can appear in the choice: the active ones and the
     * ones the project already has.
     *
     * @return Collection<int, Amenity>
     */
    #[Computed]
    public function catalog(): Collection
    {
        $current = $this->project->amenities->modelKeys();

        return Amenity::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $current))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->keyBy('id');
    }
}; ?>

<div class="space-y-4" data-test="project-amenities">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:heading size="lg">{{ __('Amenities') }}</flux:heading>

        @can('update', $project)
            <flux:button size="sm" icon="sparkles" wire:click="startEditing" data-test="choose-amenities-button">{{ __('Choose amenities') }}</flux:button>
        @endcan
    </div>

    @php($assigned = $project->amenities)

    @if ($assigned->isEmpty())
        <flux:text>{{ __('This project has no amenities yet.') }}</flux:text>
    @else
        <ul class="grid gap-2 sm:grid-cols-2">
            @foreach ($assigned as $amenity)
                <li wire:key="assigned-{{ $amenity->id }}" class="flex items-center gap-3 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                    <flux:icon :icon="$amenity->icon->value" class="text-zinc-600 dark:text-zinc-300" />
                    <flux:heading class="flex-1">{{ $amenity->name }}</flux:heading>
                    @if ($amenity->pivot)
                        <flux:badge size="sm" :color="$amenity->pivot->status->color()">{{ $amenity->pivot->status->label() }}</flux:badge>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @can('update', $project)
        <flux:modal name="project-amenities" class="md:w-[32rem]">
            <form wire:submit="save" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Amenities of :name', ['name' => $project->name]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Drag to change the order. "Planned" means it is not built yet: the public site says so.') }}</flux:text>
                </div>

                @error('amenities')
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                @enderror

                @if ($choices !== [])
                    <ul class="space-y-2" wire:sort="moveChoice" data-test="amenity-choices">
                        @foreach ($choices as $index => $choice)
                            @php($amenity = $this->catalog->get($choice['amenity_id']))
                            <li wire:key="choice-{{ $choice['amenity_id'] }}" wire:sort:item="{{ $choice['amenity_id'] }}" class="flex items-center gap-2 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                                <flux:icon icon="bars-2" variant="micro" class="cursor-grab text-zinc-400" />
                                @if ($amenity)
                                    <flux:icon :icon="$amenity->icon->value" variant="mini" class="text-zinc-600 dark:text-zinc-300" />
                                    <span class="flex-1 text-sm">{{ $amenity->name }}</span>
                                @else
                                    <span class="flex-1 text-sm">—</span>
                                @endif
                                <div wire:sort:ignore class="flex items-center gap-1">
                                    <flux:select wire:model="choices.{{ $index }}.status" size="sm" class="w-44">
                                        @foreach (AmenityStatus::options() as $value => $label)
                                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeChoice({{ $choice['amenity_id'] }})" :aria-label="__('Remove')" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @php($available = $this->catalog->filter(fn ($amenity) => $amenity->is_active && ! in_array($amenity->id, array_column($choices, 'amenity_id'), true)))

                @if ($available->isNotEmpty())
                    <div class="flex items-end gap-2">
                        <flux:select wire:model="amenityToAdd" :label="__('Add an amenity')" :placeholder="__('Choose an amenity')" class="flex-1">
                            @foreach ($available as $amenity)
                                <flux:select.option :value="$amenity->id" wire:key="available-{{ $amenity->id }}">{{ $amenity->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:button icon="plus" wire:click="addChoice" data-test="add-amenity-button">{{ __('Add') }}</flux:button>
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="save-amenities-button">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
