<?php

use App\Models\Project;
use App\Support\Format;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Projects')] class extends Component {
    use WithPagination;

    #[Url(as: 'buscar', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Project::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Project>
     */
    #[Computed]
    public function projects(): LengthAwarePaginator
    {
        return Project::query()
            ->with('municipality.department')
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->orderBy('name')
            ->paginate(20);
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Projects') }}</flux:heading>
            <flux:subheading>{{ __('Projects, their location and their financing terms.') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('arrange', \App\Models\Project::class)
                <flux:button icon="arrows-up-down" :href="route('projects.arrange')" wire:navigate data-test="arrange-projects-button">
                    {{ __('Order on the site') }}
                </flux:button>
            @endcan
            @can('create', \App\Models\Project::class)
                <flux:button variant="primary" icon="plus" :href="route('projects.create')" wire:navigate data-test="new-project-button">
                    {{ __('New project') }}
                </flux:button>
            @endcan
        </div>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name')" class="max-w-sm" />

    <flux:table :paginate="$this->projects">
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Location') }}</flux:table.column>
            <flux:table.column>{{ __('Zone') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('Updated') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->projects as $project)
                <flux:table.row :key="$project->id">
                    <flux:table.cell variant="strong">
                        <flux:link :href="route('projects.show', $project)" wire:navigate>{{ $project->name }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($project->municipality)
                            {{ $project->municipality->name }}, {{ $project->municipality->department->name }}
                        @else
                            <flux:text size="sm">{{ __('No location') }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $project->zone?->label() }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($project->isPublished())
                            <flux:badge size="sm" color="green">{{ __('Published') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="zinc">{{ __('Draft') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ Format::dateTime($project->updated_at) }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5">{{ __('No projects yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
