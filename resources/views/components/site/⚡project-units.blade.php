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
 * The units of a public project page, 50 per page, filtered by status and
 * type in the URL (estado, tipo). Sold and not available units show no
 * price. Public properties are only the project's id and slug and the
 * filters: the units are read with their public columns on each render.
 */
new class extends Component {
    use WithPagination;

    public const PAGE_NAME = 'pagina';

    #[Locked]
    public int $projectId;

    #[Locked]
    public string $projectSlug;

    #[Url(as: 'estado', except: '')]
    public string $status = '';

    #[Url(as: 'tipo', except: '')]
    public string $type = '';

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

<section aria-labelledby="units" data-test="project-units">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h2 id="units" class="font-display text-2xl font-extrabold text-night">{{ __('Units') }}</h2>

        <div class="flex flex-wrap gap-3">
            <x-site.select id="units-status" :label="__('Status')" wire:model.live="status">
                <option value="" @selected($status === '')>{{ __('Any status') }}</option>
                @foreach (PublicUnitStatus::options() as $value => $label)
                    <option value="{{ $value }}" wire:key="status-{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </x-site.select>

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

    <div wire:loading.class="opacity-60" class="mt-4 transition-opacity">
        @if ($this->units->isEmpty())
            <p class="rounded-[20px] border border-line p-6 text-center text-muted">{{ __('No units match these filters.') }}</p>
        @else
            <div class="overflow-x-auto rounded-[20px] border border-line">
                <table class="w-full min-w-[36rem] text-left">
                    <thead class="bg-sand text-sm text-night">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-bold">{{ __('Unit') }}</th>
                            <th scope="col" class="px-4 py-3 font-bold">{{ __('Type') }}</th>
                            <th scope="col" class="px-4 py-3 font-bold">{{ __('Area') }}</th>
                            <th scope="col" class="px-4 py-3 font-bold">{{ __('Status') }}</th>
                            <th scope="col" class="px-4 py-3 text-right font-bold">{{ __('Price') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($this->units as $unit)
                            @php($publicStatus = $unit->publicStatus())
                            <tr wire:key="unit-{{ $unit->id }}" data-test="unit-row">
                                <td class="px-4 py-3">
                                    <a href="{{ route('site.unit', ['slug' => $projectSlug, 'unit' => $unit->id]) }}" class="font-bold text-dream underline">{{ $unit->code }}</a>
                                </td>
                                <td class="px-4 py-3 text-muted">{{ $unit->type->label() }}</td>
                                <td class="px-4 py-3 text-muted">{{ Format::area($unit->area_m2) }}</td>
                                <td class="px-4 py-3"><x-site.badge :status="$publicStatus" /></td>
                                <td class="px-4 py-3 text-right font-bold text-dream">
                                    @if ($publicStatus->showsPrice())
                                        {{ Format::money($unit->price) }}
                                    @else
                                        <span class="sr-only">{{ __('No price') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-6">
                {{ $this->units->links('partials.site.pagination') }}
            </div>
        @endif
    </div>
</section>
