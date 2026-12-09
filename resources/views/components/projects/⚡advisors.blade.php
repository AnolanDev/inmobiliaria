<?php

use App\Actions\Projects\SetProjectAdvisors;
use App\Models\Advisor;
use App\Models\Project;
use App\Support\ColombianPhone;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * Who attends a project, in its own order. Administrators and editors
 * choose and sort the advisors; everyone else only sees them. The public
 * site shows only the public ones, in this order (Advisor::forPublicSite).
 */
new class extends Component {
    #[Locked]
    public Project $project;

    /** @var list<string> the choice being edited, in order */
    public array $advisorIds = [];

    public string $advisorToAdd = '';

    public function mount(): void
    {
        $this->loadChoice();
    }

    /**
     * Opens the choice as it is saved, discarding any unsaved change.
     */
    public function startEditing(): void
    {
        $this->authorize('update', $this->project);

        $this->loadChoice();
        $this->advisorToAdd = '';
        $this->resetErrorBag();
        Flux::modal('project-advisors')->show();
    }

    public function addAdvisor(): void
    {
        $this->authorize('update', $this->project);

        if ($this->advisorToAdd !== '' && ! in_array($this->advisorToAdd, $this->advisorIds, true)) {
            $this->advisorIds[] = $this->advisorToAdd;
        }

        $this->advisorToAdd = '';
    }

    public function removeAdvisor(string $advisorId): void
    {
        $this->authorize('update', $this->project);

        $this->advisorIds = array_values(array_filter($this->advisorIds, fn (string $id): bool => $id !== $advisorId));
    }

    /**
     * Called by wire:sort with the advisor and its new zero-based position.
     * Only reorders the choice being edited: nothing is saved until save().
     */
    public function moveAdvisor(string $advisorId, int $position): void
    {
        $this->authorize('update', $this->project);

        if (! in_array($advisorId, $this->advisorIds, true)) {
            return;
        }

        $rest = array_values(array_filter($this->advisorIds, fn (string $id): bool => $id !== $advisorId));
        array_splice($rest, max(0, min($position, count($rest))), 0, [$advisorId]);
        $this->advisorIds = $rest;
    }

    public function save(SetProjectAdvisors $setProjectAdvisors): void
    {
        $this->authorize('update', $this->project);

        $setProjectAdvisors->handle($this->project, $this->advisorIds);

        Flux::modal('project-advisors')->close();
        Flux::toast(variant: 'success', text: __('Advisors saved.'));
    }

    private function loadChoice(): void
    {
        $this->advisorIds = $this->project->advisors()->pluck('advisors.id')->map(fn (int $id): string => (string) $id)->all();
    }

    /**
     * @return Collection<int, Advisor>
     */
    #[Computed]
    public function allAdvisors(): Collection
    {
        return Advisor::query()->orderBy('sort_order')->orderBy('name')->get()->keyBy('id');
    }
}; ?>

<div class="space-y-4" data-test="project-advisors">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:heading size="lg">{{ __('Advisors') }}</flux:heading>

        @can('update', $project)
            <flux:button size="sm" icon="user-group" wire:click="startEditing" data-test="choose-advisors-button">{{ __('Choose advisors') }}</flux:button>
        @endcan
    </div>

    @php($assigned = $project->advisors)

    @if ($assigned->isEmpty())
        <flux:text>{{ __('No advisors attend this project yet.') }}</flux:text>
    @else
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($assigned as $advisor)
                <li wire:key="assigned-{{ $advisor->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <flux:heading>{{ $advisor->name }}</flux:heading>
                        <flux:text size="sm">
                            {{ collect([$advisor->phone ? ColombianPhone::format($advisor->phone) : null, $advisor->email])->filter()->implode(' · ') }}
                        </flux:text>
                    </div>
                    @if ($advisor->is_public)
                        <flux:badge size="sm" color="green">{{ __('Public') }}</flux:badge>
                    @else
                        <flux:badge size="sm" color="zinc">{{ __('Not public') }}</flux:badge>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @can('update', $project)
        <flux:modal name="project-advisors" class="md:w-96">
            <form wire:submit="save" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Advisors of :name', ['name' => $project->name]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Drag to change the order: the public site shows them in this order, and only the public ones.') }}</flux:text>
                </div>

                @error('advisor_ids')
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                @enderror

                @if ($this->allAdvisors->isEmpty())
                    <flux:text>
                        {{ __('There are no advisor profiles yet.') }}
                        <flux:link :href="route('advisors.create')" wire:navigate>{{ __('Create one') }}</flux:link>
                    </flux:text>
                @else
                    @if ($advisorIds !== [])
                        <ul class="space-y-2" wire:sort="moveAdvisor" data-test="advisor-choices">
                            @foreach ($advisorIds as $advisorId)
                                @php($advisor = $this->allAdvisors->get((int) $advisorId))
                                <li wire:key="choice-{{ $advisorId }}" wire:sort:item="{{ $advisorId }}" class="flex items-center gap-2 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                                    <flux:icon icon="bars-2" variant="micro" class="cursor-grab text-zinc-400" />
                                    <span class="flex-1 text-sm">
                                        {{ $advisor?->name ?? '—' }}
                                        @if ($advisor !== null && ! $advisor->is_public)
                                            <flux:badge size="sm" color="zinc" class="ms-1">{{ __('Not public') }}</flux:badge>
                                        @endif
                                    </span>
                                    <div wire:sort:ignore>
                                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeAdvisor('{{ $advisorId }}')" :aria-label="__('Remove')" />
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @php($available = $this->allAdvisors->reject(fn ($advisor) => in_array((string) $advisor->id, $advisorIds, true)))

                    @if ($available->isNotEmpty())
                        <div class="flex items-end gap-2">
                            <flux:select wire:model="advisorToAdd" :label="__('Add an advisor')" :placeholder="__('Choose an advisor')" class="flex-1">
                                @foreach ($available as $advisor)
                                    <flux:select.option :value="(string) $advisor->id" wire:key="available-{{ $advisor->id }}">{{ $advisor->name }}{{ $advisor->is_public ? '' : ' ('.__('Not public').')' }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:button icon="plus" wire:click="addAdvisor" data-test="add-advisor-button">{{ __('Add') }}</flux:button>
                        </div>
                    @endif
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
