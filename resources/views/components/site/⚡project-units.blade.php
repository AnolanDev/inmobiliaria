<?php

use App\Enums\PublicUnitStatus;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Unit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The units of a public project page as cards, 50 per page. The page
 * offers "Todos | Disponibles" (estado), "Por tamaño" (orden=tamano: from
 * the smallest to the largest area, combined with either) and the type
 * (tipo) when the project has more than one. The URL still takes the
 * other public statuses in estado (reserved, sold, unavailable), though
 * the page no longer offers them. Sold and not available units show no
 * price. Public properties are only the project's id and slug and the
 * filters: the units are read with their public columns on each render.
 * A project without units shows no block at all.
 */
new class extends Component {
    use WithPagination;

    public const PAGE_NAME = 'pagina';

    /** The value of "orden" that sorts by area. */
    public const SORT_BY_SIZE = 'tamano';

    #[Locked]
    public int $projectId;

    #[Locked]
    public string $projectSlug;

    #[Url(as: 'estado', except: '')]
    public string $status = '';

    #[Url(as: 'tipo', except: '')]
    public string $type = '';

    #[Url(as: 'orden', except: '')]
    public string $sort = '';

    public function showAll(): void
    {
        $this->status = '';
        $this->resetPage(self::PAGE_NAME);
    }

    public function showAvailable(): void
    {
        $this->status = PublicUnitStatus::Available->value;
        $this->resetPage(self::PAGE_NAME);
    }

    public function toggleSortBySize(): void
    {
        $this->sort = $this->sort === self::SORT_BY_SIZE ? '' : self::SORT_BY_SIZE;
        $this->resetPage(self::PAGE_NAME);
    }

    public function updated(): void
    {
        $this->resetPage(self::PAGE_NAME);
    }

    /**
     * @return LengthAwarePaginator<int, Unit>
     */
    #[Computed]
    public function units(): LengthAwarePaginator
    {
        return Unit::forPublicSite()
            ->where('units.project_id', $this->projectId)
            ->whereHas('project', fn (Builder $project) => $project->published())
            ->when(PublicUnitStatus::tryFrom($this->status), fn (Builder $query, PublicUnitStatus $status) => match ($status) {
                PublicUnitStatus::Available => $query->forSale(),
                PublicUnitStatus::Reserved => $query->where('units.status', UnitStatus::Available)->whereHas('currentReservation'),
                PublicUnitStatus::Sold => $query->where('units.status', UnitStatus::Sold),
                PublicUnitStatus::Unavailable => $query->where('units.status', UnitStatus::Blocked),
            })
            ->when(UnitType::tryFrom($this->type), fn (Builder $query, UnitType $type) => $query->where('units.type', $type))
            ->when($this->sort === self::SORT_BY_SIZE, fn (Builder $query) => $query->orderBy('units.area_m2'))
            ->orderBy('units.code')
            ->paginate(50, pageName: self::PAGE_NAME);
    }

    /**
     * The unit types this project has; the type filter only appears with more than one.
     * Reads only the type column, not whole units, so it needs no forPublicSite().
     *
     * @return list<UnitType>
     */
    #[Computed]
    public function types(): array
    {
        return Unit::query()
            ->where('units.project_id', $this->projectId)
            ->whereHas('project', fn (Builder $project) => $project->published())
            ->distinct()
            ->orderBy('type')
            ->pluck('type')
            ->map(fn (UnitType|string $type): UnitType => $type instanceof UnitType ? $type : UnitType::from($type))
            ->values()
            ->all();
    }
}; ?>

@use('App\Support\Format')

@php
    $pillClasses = 'inline-flex min-h-11 items-center gap-2 rounded-full border px-5 text-sm font-bold transition focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout focus-visible:ring-offset-2 focus-visible:ring-offset-night motion-reduce:transition-none';
    $pressed = 'border-night bg-night text-white';
    $notPressed = 'border-field bg-white text-night hover:border-night';
@endphp

<div>
    {{-- Without any unit (or once the project is unpublished), nothing to show: no block, not even its title. --}}
    @if ($this->types !== [])
    <section aria-labelledby="units" class="grid gap-6" data-test="project-units">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h2 id="units" class="font-display text-3xl font-black text-night">{{ __('Units') }}</h2>

            <div class="flex flex-wrap items-center gap-2">
                <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Show') }}">
                    <button type="button" wire:click="showAll" aria-pressed="{{ $status === '' ? 'true' : 'false' }}" class="{{ $pillClasses }} {{ $status === '' ? $pressed : $notPressed }}" data-test="units-all">{{ __('Any status') }}</button>
                    <button type="button" wire:click="showAvailable" aria-pressed="{{ $status === PublicUnitStatus::Available->value ? 'true' : 'false' }}" class="{{ $pillClasses }} {{ $status === PublicUnitStatus::Available->value ? $pressed : $notPressed }}" data-test="units-available">{{ __('Available units') }}</button>
                </div>
                <button type="button" wire:click="toggleSortBySize" aria-pressed="{{ $sort === $this::SORT_BY_SIZE ? 'true' : 'false' }}" class="{{ $pillClasses }} {{ $sort === $this::SORT_BY_SIZE ? $pressed : $notPressed }}" data-test="units-by-size">
                    <flux:icon.arrows-up-down variant="mini" />
                    {{ __('By size') }}
                </button>

                @if (count($this->types) > 1)
                    <x-site.select id="units-type" :label="__('Unit type')" wire:model.live="type">
                        <option value="" @selected($type === '')>{{ __('Any type') }}</option>
                        @foreach ($this->types as $option)
                            <option value="{{ $option->value }}" wire:key="type-{{ $option->value }}" @selected($type === $option->value)>{{ $option->label() }}</option>
                        @endforeach
                    </x-site.select>
                @endif
            </div>
        </div>

        <div wire:loading.class="opacity-60" class="transition-opacity motion-reduce:transition-none">
            @if ($this->units->isEmpty())
                <p class="border-y border-line py-10 text-center text-muted">{{ __('No units match these filters.') }}</p>
            @else
                <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($this->units as $unit)
                        @php($publicStatus = $unit->publicStatus())
                        <li
                            wire:key="unit-{{ $unit->id }}"
                            class="group relative flex flex-col gap-3 rounded-[20px] bg-white p-5 ring-1 ring-line transition duration-300 ease-out focus-within:ring-[3px] focus-within:ring-dream hover:-translate-y-1 hover:shadow-lg motion-reduce:transition-none motion-reduce:hover:translate-y-0"
                            data-test="unit-row"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <h3 class="font-display text-xl leading-tight font-extrabold text-night">
                                    {{-- The whole card opens the unit page. --}}
                                    <a href="{{ route('site.unit', ['slug' => $projectSlug, 'unit' => $unit->id]) }}" class="no-underline after:absolute after:inset-0 focus:outline-none">{{ $unit->code }}</a>
                                </h3>
                                <x-site.badge :status="$publicStatus" />
                            </div>
                            <p class="text-muted">{{ $unit->type->label() }} · {{ Format::area($unit->area_m2) }}</p>
                            <p class="mt-auto border-t border-line pt-3 font-display text-xl font-extrabold text-dream">
                                @if ($publicStatus->showsPrice())
                                    {{ Format::money($unit->price) }}
                                @else
                                    <span class="text-base font-bold text-muted">{{ __('No price') }}</span>
                                @endif
                            </p>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-6">
                    {{ $this->units->links('partials.site.pagination') }}
                </div>
            @endif
        </div>
    </section>
    @endif
</div>
