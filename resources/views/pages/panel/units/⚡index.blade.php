<?php

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use App\Support\Format;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/*
 * The units of a project. Every role sees them; only administrators create
 * them or load them from a CSV. Units are never deleted.
 */
new class extends Component {
    use WithPagination;

    public Project $project;

    #[Url(as: 'buscar', except: '')]
    public string $search = '';

    #[Url(as: 'estado', except: '')]
    public string $status = '';

    /** The status filter for available units with a current reservation. */
    public const RESERVED = 'reserved';

    #[Url(as: 'tipo', except: '')]
    public string $type = '';

    public function mount(Project $project): void
    {
        $this->authorize('viewAny', Unit::class);
        $this->project = $project;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'type'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Unit>
     */
    #[Computed]
    public function units(): LengthAwarePaginator
    {
        $status = UnitStatus::tryFrom($this->status);
        $type = UnitType::tryFrom($this->type);
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->search));

        return $this->project->units()
            // "Reserved" is not stored: an available unit with a current reservation.
            ->when($this->status === self::RESERVED, fn ($query) => $query->where('status', UnitStatus::Available)->whereHas('currentReservation'))
            ->when($status === UnitStatus::Available, fn ($query) => $query->whereDoesntHave('currentReservation'))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->when($search !== '', fn ($query) => $query->where('code', 'like', '%'.$search.'%'))
            ->with('currentReservation')
            ->orderBy('code')
            ->paginate(50);
    }

    /**
     * The custom mark tells which units follow the project's reference value:
     * an internal rule, only for administrators.
     */
    #[Computed]
    public function canSeeInternalRules(): bool
    {
        return Gate::allows('manageInternalRules', Project::class);
    }

    /**
     * @return array{available: int, reserved: int, blocked: int, sold: int}
     */
    #[Computed]
    public function counts(): array
    {
        return $this->project->unitCounts();
    }

    public function render(): View
    {
        return $this->view()->title(__('Units of :project', ['project' => $this->project->name]));
    }
}; ?>

<section class="w-full space-y-6">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:breadcrumbs class="mb-2">
                <flux:breadcrumbs.item :href="route('projects.index')" wire:navigate>{{ __('Projects') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item :href="route('projects.show', $project)" wire:navigate>{{ $project->name }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ __('Units') }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">{{ __('Units') }}</flux:heading>
            <flux:subheading data-test="unit-counts">
                {{ __(':available available · :reserved reserved · :blocked blocked · :sold sold', $this->counts) }}
            </flux:subheading>
        </div>

        <div class="flex gap-2">
            @can('import', \App\Models\Unit::class)
                <flux:button icon="arrow-up-tray" :href="route('units.import', $project)" wire:navigate data-test="import-units-button">
                    {{ __('Load from CSV') }}
                </flux:button>
            @endcan
            @can('create', \App\Models\Unit::class)
                <flux:button variant="primary" icon="plus" :href="route('units.create', $project)" wire:navigate data-test="new-unit-button">
                    {{ __('New unit') }}
                </flux:button>
            @endcan
        </div>
    </div>

    <div class="flex flex-wrap gap-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by code')" class="max-w-xs" />

        <flux:select wire:model.live="status" class="max-w-48">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (UnitStatus::options() as $value => $label)
                <flux:select.option :value="$value" wire:key="status-{{ $value }}">{{ $label }}</flux:select.option>
                @if ($value === UnitStatus::Available->value)
                    <flux:select.option :value="$this::RESERVED" wire:key="status-reserved">{{ __('Reserved') }}</flux:select.option>
                @endif
            @endforeach
        </flux:select>

        <flux:select wire:model.live="type" class="max-w-48">
            <flux:select.option value="">{{ __('All types') }}</flux:select.option>
            @foreach (UnitType::options() as $value => $label)
                <flux:select.option :value="$value" wire:key="type-{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->units">
        <flux:table.columns>
            <flux:table.column>{{ __('Code') }}</flux:table.column>
            <flux:table.column>{{ __('Type') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Area') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Value per m²') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Price') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->units as $unit)
                <flux:table.row :key="$unit->id">
                    <flux:table.cell variant="strong">
                        <flux:link :href="route('units.show', $unit)" wire:navigate>{{ $unit->code }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell>{{ $unit->type->label() }}</flux:table.cell>
                    <flux:table.cell align="end">{{ Format::area($unit->area_m2) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        {{ Format::money($unit->price_per_m2) }}
                        @if ($unit->price_per_m2_is_custom && $this->canSeeInternalRules)
                            <flux:badge size="sm" color="blue" class="ms-1">{{ __('Custom') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">{{ Format::money($unit->price) }}</flux:table.cell>
                    <flux:table.cell>
                        {{-- A reserved unit is stored as available: it shows only "Reserved", as the summary counts it. --}}
                        @if ($unit->currentReservation !== null)
                            <flux:badge size="sm" color="sky" data-test="unit-reserved-{{ $unit->id }}">{{ __('Reserved') }}</flux:badge>
                        @else
                            <flux:badge size="sm" :color="$unit->status->color()" data-test="unit-status-{{ $unit->id }}">{{ $unit->status->label() }}</flux:badge>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">{{ __('No units yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
