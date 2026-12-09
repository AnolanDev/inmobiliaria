<?php

use App\Enums\AmenityStatus;
use App\Enums\UnitType;
use App\Enums\Zone;
use App\Models\Amenity;
use App\Models\Country;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\Project;
use App\Support\LotSizeRange;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The public project catalog: on the home page (9 per page, with the hero)
 * and on /proyectos (12). Filters live in the URL with Spanish keys and a
 * value that is not valid is ignored. "Available" means for sale now
 * (Unit::forSale()): the type, size and price filters, the count and
 * "From $ X" only look at those units, and one same unit must match all
 * three. The lot sizes of each card ("Lots from 250 to 1.200 m²") look at
 * every unit for sale. The size ranges come from config/catalog.php.
 */
new class extends Component {
    use WithPagination;

    public const PAGE_NAME = 'pagina';

    /**
     * What "Precio hasta" offers, whole COP.
     */
    public const PRICE_CEILINGS = [50_000_000, 80_000_000, 100_000_000, 150_000_000, 200_000_000, 300_000_000, 500_000_000];

    #[Locked]
    public int $perPage = 12;

    #[Locked]
    public bool $home = false;

    #[Url(as: 'pais', except: '')]
    public string $country = '';

    #[Url(as: 'departamento', except: '')]
    public string $department = '';

    #[Url(as: 'municipio', except: '')]
    public string $municipality = '';

    #[Url(as: 'zona', except: '')]
    public string $zone = '';

    #[Url(as: 'tipo', except: '')]
    public string $type = '';

    #[Url(as: 'tamano', except: '')]
    public string $size = '';

    #[Url(as: 'precio_hasta', except: '')]
    public string $maxPrice = '';

    #[Url(as: 'amenidad', except: '')]
    public string $amenity = '';

    public function updated(string $property): void
    {
        if ($property === 'country') {
            $this->department = '';
        }

        if (in_array($property, ['country', 'department'], true)) {
            $this->municipality = '';
        }

        $this->resetPage(self::PAGE_NAME);
    }

    public function search(): void
    {
        $this->resetPage(self::PAGE_NAME);
    }

    public function clearFilters(): void
    {
        $this->reset('country', 'department', 'municipality', 'zone', 'type', 'size', 'maxPrice', 'amenity');
        $this->resetPage(self::PAGE_NAME);
    }

    /**
     * @return LengthAwarePaginator<int, Project>
     */
    #[Computed]
    public function projects(): LengthAwarePaginator
    {
        $type = UnitType::tryFrom($this->type);
        $size = LotSizeRange::fromKey($this->size);
        $maxPrice = $this->selectedMaxPrice();
        $forSale = fn (Builder $units) => $units->forSale()
            ->when($type, fn (Builder $units, UnitType $type) => $units->where('units.type', $type))
            ->when($size, fn (Builder $units, LotSizeRange $size) => $size->apply($units));
        $anyForSale = fn (Builder $units) => $units->forSale();

        return Project::forPublicSite()
            ->withCount(['units as available_units' => $forSale])
            ->withMin(['units as lowest_price' => $forSale], 'price')
            ->withMin(['units as smallest_area' => $anyForSale], 'area_m2')
            ->withMax(['units as largest_area' => $anyForSale], 'area_m2')
            ->withCount(['units as units_not_lots' => fn (Builder $units) => $anyForSale($units)->where('units.type', '<>', UnitType::Lot)])
            ->with(['cover', 'municipality.department', 'amenities'])
            ->when(Zone::tryFrom($this->zone), fn (Builder $query, Zone $zone) => $query->where('projects.zone', $zone))
            ->when($this->selectedId($this->municipality), fn (Builder $query, int $id) => $query->where('projects.municipality_id', $id))
            ->when($this->selectedId($this->department), fn (Builder $query, int $id) => $query->whereIn(
                'projects.municipality_id',
                Municipality::query()->select('id')->where('department_id', $id),
            ))
            ->when($this->showCountry() ? $this->selectedId($this->country) : null, fn (Builder $query, int $id) => $query->whereIn(
                'projects.municipality_id',
                Municipality::query()->select('municipalities.id')
                    ->join('departments', 'departments.id', '=', 'municipalities.department_id')
                    ->where('departments.country_id', $id),
            ))
            ->when($type !== null || $size !== null || $maxPrice !== null, fn (Builder $query) => $query->whereHas(
                'units',
                fn (Builder $units) => $forSale($units)
                    ->when($maxPrice, fn (Builder $units, int $maxPrice) => $units->where('units.price', '<=', $maxPrice)),
            ))
            ->when($this->selectedId($this->amenity), fn (Builder $query, int $id) => $query->whereHas(
                'amenities',
                fn (Builder $amenities) => $amenities->whereKey($id)->whereIn('amenity_project.status', $this->countingAmenityStatuses()),
            ))
            ->orderByDesc('projects.published_at')
            ->orderByDesc('projects.id')
            ->paginate($this->perPage, pageName: self::PAGE_NAME);
    }

    /**
     * The country filter only appears when there is more than one country.
     */
    #[Computed]
    public function showCountry(): bool
    {
        return Country::query()->count() > 1;
    }

    /**
     * Countries with published projects.
     *
     * @return Collection<int, Country>
     */
    #[Computed]
    public function countries(): Collection
    {
        if (! $this->showCountry()) {
            return new Collection;
        }

        return Country::query()
            ->whereIn('id', Department::query()->select('country_id')->whereIn('id', $this->departmentsWithProjects()))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Departments with published projects (of the chosen country, if any).
     *
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        $country = $this->showCountry() ? $this->selectedId($this->country) : null;

        return Department::query()
            ->whereIn('id', $this->departmentsWithProjects())
            ->when($country, fn (Builder $query, int $id) => $query->where('country_id', $id))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Municipalities with published projects in the chosen department.
     *
     * @return Collection<int, Municipality>
     */
    #[Computed]
    public function municipalities(): Collection
    {
        $department = $this->selectedId($this->department);

        if ($department === null) {
            return new Collection;
        }

        return Municipality::query()
            ->where('department_id', $department)
            ->whereIn('id', Project::forPublicSite()->select('projects.municipality_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * The active amenity catalog.
     *
     * @return Collection<int, Amenity>
     */
    #[Computed]
    public function amenities(): Collection
    {
        return Amenity::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);
    }

    public function hasFilters(): bool
    {
        return collect([$this->country, $this->department, $this->municipality, $this->zone, $this->type, $this->size, $this->maxPrice, $this->amenity])
            ->contains(fn (string $value): bool => $value !== '');
    }

    /**
     * @return Builder<Municipality>
     */
    private function departmentsWithProjects(): Builder
    {
        return Municipality::query()
            ->select('department_id')
            ->whereIn('id', Project::forPublicSite()->select('projects.municipality_id'));
    }

    /**
     * An id from the URL, or null when it is not a positive whole number.
     */
    private function selectedId(string $value): ?int
    {
        return preg_match('/^[1-9]\d{0,9}$/', $value) === 1 ? (int) $value : null;
    }

    private function selectedMaxPrice(): ?int
    {
        return in_array((int) $this->maxPrice, self::PRICE_CEILINGS, true) && ctype_digit($this->maxPrice)
            ? (int) $this->maxPrice
            : null;
    }

    /**
     * @return list<string>
     */
    private function countingAmenityStatuses(): array
    {
        return array_values(array_map(
            fn (AmenityStatus $status): string => $status->value,
            array_filter(AmenityStatus::cases(), fn (AmenityStatus $status): bool => $status->countsForFilter()),
        ));
    }
}; ?>

@use('App\Support\Format')

<div>
    <section class="bg-sand">
        <x-site.container class="py-10 sm:py-14">
            @if ($home)
                <x-site.label class="text-night">{{ __('Rural · tourist · urban projects') }}</x-site.label>
                {{-- The cover title and subtitle come from the site settings; generic while they are empty. --}}
                @php($siteSettings = \App\Models\SiteSetting::current())
                @php([$beforeHighlight, $highlight, $afterHighlight] = $siteSettings->heroTitleParts())
                <h1 class="mt-3 max-w-3xl font-display text-4xl leading-tight font-black text-night sm:text-5xl" data-test="hero-title">{{ $beforeHighlight }}<span class="text-dream">{{ $highlight }}</span>{{ $afterHighlight }}</h1>
                <p class="mt-4 max-w-2xl text-lg text-muted">{{ $siteSettings->heroSubtitle() }}</p>
            @else
                <h1 class="font-display text-4xl leading-tight font-black text-earth">{{ __('Projects') }}</h1>
                <p class="mt-3 max-w-2xl text-lg text-muted">{{ __('Find your project by zone, place, price or amenity.') }}</p>
            @endif

            <div x-data="{ open: false }" class="mt-8">
                <x-site.button variant="secondary" class="w-full sm:hidden" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-controls="catalog-filters">
                    {{ __('Filter projects') }}
                </x-site.button>

                <form
                    id="catalog-filters"
                    wire:submit="search"
                    autocomplete="off"
                    x-bind:class="open ? 'grid' : 'hidden sm:grid'"
                    class="mt-4 hidden gap-4 rounded-[20px] border border-line bg-white p-5 sm:mt-0 sm:grid sm:grid-cols-2 lg:grid-cols-3"
                    role="search"
                    aria-label="{{ __('Search projects') }}"
                >
                    @if ($this->showCountry)
                        <x-site.select id="filter-country" :label="__('Country')" wire:model.live="country">
                            <option value="" @selected($country === '')>{{ __('Any country') }}</option>
                            @foreach ($this->countries as $option)
                                <option value="{{ $option->id }}" wire:key="country-{{ $option->id }}" @selected($country === (string) $option->id)>{{ $option->name }}</option>
                            @endforeach
                        </x-site.select>
                    @endif

                    <x-site.select id="filter-zone" :label="__('Zone')" wire:model="zone">
                        <option value="" @selected($zone === '')>{{ __('Any zone') }}</option>
                        @foreach (Zone::options() as $value => $label)
                            <option value="{{ $value }}" wire:key="zone-{{ $value }}" @selected($zone === $value)>{{ $label }}</option>
                        @endforeach
                    </x-site.select>

                    <x-site.select id="filter-department" :label="__('Department')" wire:model.live="department">
                        <option value="" @selected($department === '')>{{ __('Any department') }}</option>
                        @foreach ($this->departments as $option)
                            <option value="{{ $option->id }}" wire:key="department-{{ $option->id }}" @selected($department === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </x-site.select>

                    <x-site.select id="filter-municipality" :label="__('Municipality')" wire:model="municipality" :disabled="$this->municipalities->isEmpty()">
                        <option value="" @selected($municipality === '')>{{ $this->municipalities->isEmpty() ? __('Choose a department first') : __('Any municipality') }}</option>
                        @foreach ($this->municipalities as $option)
                            <option value="{{ $option->id }}" wire:key="municipality-{{ $option->id }}" @selected($municipality === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </x-site.select>

                    <x-site.select id="filter-type" :label="__('Unit type')" wire:model="type">
                        <option value="" @selected($type === '')>{{ __('Any type') }}</option>
                        @foreach (UnitType::options() as $value => $label)
                            <option value="{{ $value }}" wire:key="type-{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </x-site.select>

                    <x-site.select id="filter-size" :label="__('Lot size')" wire:model="size">
                        <option value="" @selected($size === '')>{{ __('Any size') }}</option>
                        @foreach (LotSizeRange::all() as $range)
                            <option value="{{ $range->key() }}" wire:key="size-{{ $range->key() }}" @selected($size === $range->key())>{{ $range->label() }}</option>
                        @endforeach
                    </x-site.select>

                    <x-site.select id="filter-price" :label="__('Price up to')" wire:model="maxPrice">
                        <option value="" @selected($maxPrice === '')>{{ __('Any price') }}</option>
                        @foreach ($this::PRICE_CEILINGS as $ceiling)
                            <option value="{{ $ceiling }}" wire:key="price-{{ $ceiling }}" @selected($maxPrice === (string) $ceiling)>{{ Format::money($ceiling) }}</option>
                        @endforeach
                    </x-site.select>

                    <x-site.select id="filter-amenity" :label="__('Amenity')" wire:model="amenity">
                        <option value="" @selected($amenity === '')>{{ __('Any amenity') }}</option>
                        @foreach ($this->amenities as $option)
                            <option value="{{ $option->id }}" wire:key="amenity-{{ $option->id }}" @selected($amenity === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </x-site.select>

                    <div class="flex flex-wrap items-end gap-3 sm:col-span-2 lg:col-span-3">
                        <x-site.button type="submit">{{ __('Search projects') }}</x-site.button>
                        @if ($this->hasFilters())
                            <x-site.button variant="secondary" wire:click="clearFilters">{{ __('Clear filters') }}</x-site.button>
                        @endif
                    </div>
                </form>
            </div>
        </x-site.container>
    </section>

    <section class="scroll-mt-4" aria-labelledby="catalog-results">
        <x-site.container class="py-10">
            <h2 id="catalog-results" class="sr-only">{{ __('Projects') }}</h2>

            <div wire:loading.class="opacity-60" class="transition-opacity">
                @if ($this->projects->isEmpty())
                    <div class="rounded-[20px] border border-line bg-white p-8 text-center">
                        @if ($this->hasFilters())
                            <p class="font-display text-xl font-extrabold text-night">{{ __('No projects match your search.') }}</p>
                            <p class="mt-2 text-muted">{{ __('Try other filters or clear them to see every project.') }}</p>
                        @else
                            <p class="font-display text-xl font-extrabold text-night">{{ __('There are no published projects yet.') }}</p>
                        @endif
                    </div>
                @else
                    <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($this->projects as $project)
                            <x-site.project-card :project="$project" :eager="$loop->first" wire:key="project-{{ $project->id }}" />
                        @endforeach
                    </div>

                    <div class="mt-10">
                        {{ $this->projects->links('partials.site.pagination') }}
                    </div>
                @endif
            </div>
        </x-site.container>
    </section>
</div>
