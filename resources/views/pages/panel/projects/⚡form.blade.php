<?php

use App\Actions\Amenities\FindOrCreateAmenity;
use App\Actions\Projects\SaveProject;
use App\Actions\Projects\SetProjectAmenities;
use App\Enums\AmenityStatus;
use App\Enums\Zone;
use App\Models\Amenity;
use App\Models\Country;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\Project;
use App\Support\MoneyInput;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
 * Create and edit a project (administrators and editors). Location is chosen
 * country → department → municipality; the country select only appears when
 * there is more than one country. Only the municipality is stored, and it is
 * required (only imported drafts may lack it until someone edits them).
 *
 * The project only sets the rules: the reference value per m² and the fixed
 * sale terms. The payment plan is calculated on each unit. Every role sees
 * the reference value; only administrators change it. The reservation
 * validity is an internal rule: only administrators see and change it.
 *
 * Amenities are marked here, each with its status, and saved in the same
 * transaction as the project. Their order is set on the project page
 * ("Choose amenities"): the ones the project had keep their order and new
 * ones follow in the catalog's order. Only administrators add amenities to
 * the catalog from here; an existing name is marked, never duplicated.
 */
new class extends Component {
    /** Null while creating. Livewire keeps model properties tamper-proof. */
    public ?Project $project = null;

    public string $name = '';

    public string $country_id = '';

    public string $department_id = '';

    public string $municipality_id = '';

    public string $zone = '';

    public string $description = '';

    public string $reservation_amount = '';

    public string $down_payment_percent = '';

    public string $down_payment_installments = '';

    public string $balance_installments = '';

    /** Only filled and saved for administrators. */
    public string $reservation_days = '';

    /** Shown to every role, saved only for administrators. Changing it never reprices existing units. */
    public string $reference_price_per_m2 = '';

    /** @var list<string> ids of the marked amenities */
    public array $amenityIds = [];

    /** @var array<int, string> status of each marked amenity, by id */
    public array $amenityStatuses = [];

    public string $newAmenityName = '';

    public string $newAmenityIcon = '';

    public function mount(?Project $project = null): void
    {
        if ($project === null) {
            $this->authorize('create', Project::class);
        } else {
            $this->authorize('update', $project);
            $this->project = $project;
            $this->fillFrom($project);
        }

        if ($this->canManageInternalRules()) {
            $this->reservation_days = (string) ($project?->reservation_days ?? Project::DEFAULT_RESERVATION_DAYS);
        }

        if ($this->country_id === '' && $this->countries->count() === 1) {
            $this->country_id = (string) $this->countries->first()?->id;
        }
    }

    public function updatedCountryId(): void
    {
        $this->reset('department_id', 'municipality_id');
    }

    public function updatedDepartmentId(): void
    {
        $this->reset('municipality_id');
    }

    public function updatedAmenityIds(): void
    {
        foreach ($this->markedAmenityIds() as $id) {
            $this->amenityStatuses[$id] ??= AmenityStatus::Ready->value;
        }
    }

    public function startAddingAmenity(): void
    {
        $this->authorize('create', Amenity::class);

        $this->reset('newAmenityName', 'newAmenityIcon');
        $this->resetErrorBag(['newAmenityName', 'newAmenityIcon']);
        Flux::modal('new-amenity')->show();
    }

    /**
     * Adds the amenity to the catalog, or finds the one with that name, and
     * marks it in the form. Nothing of the project is saved here.
     */
    public function addAmenity(FindOrCreateAmenity $findOrCreateAmenity): void
    {
        $this->authorize('create', Amenity::class);

        try {
            $result = $findOrCreateAmenity->handle(['name' => $this->newAmenityName, 'icon' => $this->newAmenityIcon]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'newAmenityName' => $exception->errors()['name'] ?? [],
                'newAmenityIcon' => $exception->errors()['icon'] ?? [],
            ]);
        }

        $amenity = $result['amenity'];

        if (! in_array($amenity->id, $this->markedAmenityIds(), true)) {
            $this->amenityIds[] = (string) $amenity->id;
        }

        $this->amenityStatuses[$amenity->id] ??= AmenityStatus::Ready->value;
        $this->reset('newAmenityName', 'newAmenityIcon');
        unset($this->amenityCatalog);
        Flux::modal('new-amenity')->close();
        Flux::toast(variant: 'success', text: match ($result['outcome']) {
            'created' => __('Amenity added to the catalog and marked.'),
            'existing' => __('The amenity :name was already in the catalog: it is now marked.', ['name' => $amenity->name]),
            'reactivated' => __('The amenity :name was inactive: it was activated again and marked.', ['name' => $amenity->name]),
        });
    }

    public function save(SaveProject $saveProject, SetProjectAmenities $setProjectAmenities): void
    {
        if ($this->project === null) {
            $this->authorize('create', Project::class);
        } else {
            $this->authorize('update', $this->project);
        }

        $this->validate([
            'country_id' => ['nullable', Rule::exists('countries', 'id')],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('country_id', $this->country_id)],
            'municipality_id' => ['nullable', Rule::exists('municipalities', 'id')->where('department_id', $this->department_id)],
        ], [
            'department_id.exists' => __('Choose a department of the selected country.'),
            'municipality_id.exists' => __('Choose a municipality of the selected department.'),
        ]);

        $input = [
            'name' => $this->name,
            'municipality_id' => $this->municipality_id,
            'zone' => $this->zone,
            'description' => $this->description,
            'reservation_amount' => $this->reservation_amount,
            'down_payment_percent' => $this->down_payment_percent,
            'down_payment_installments' => $this->down_payment_installments,
            'balance_installments' => $this->balance_installments,
        ];

        // Checked on every save, not trusted from what the form showed.
        if ($this->canManageInternalRules()) {
            $input['reservation_days'] = $this->reservation_days;
            $input['reference_price_per_m2'] = $this->reference_price_per_m2;
        }

        // The project and its amenities are saved together, or neither is.
        $project = DB::transaction(function () use ($saveProject, $setProjectAmenities, $input): Project {
            $project = $saveProject->handle($this->project, $input);
            $setProjectAmenities->handle($project, $this->amenityChoices());

            return $project;
        });

        session()->flash('status', __('Project saved.'));

        $this->redirectRoute('projects.show', ['project' => $project], navigate: true);
    }

    /**
     * The amenities that can be marked: the active ones and the ones the
     * project already has (even if deactivated since), in the catalog's order.
     *
     * @return Collection<int, Amenity>
     */
    #[Computed]
    public function amenityCatalog(): Collection
    {
        $current = $this->project?->amenities()->pluck('amenities.id')->all() ?? [];

        return Amenity::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $current))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->keyBy('id');
    }

    #[Computed]
    public function canManageInternalRules(): bool
    {
        return Gate::allows('manageInternalRules', Project::class);
    }

    /**
     * @return Collection<int, Country>
     */
    #[Computed]
    public function countries(): Collection
    {
        return Country::query()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        if ($this->country_id === '') {
            return new Collection;
        }

        return Department::query()->where('country_id', $this->country_id)->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Municipality>
     */
    #[Computed]
    public function municipalities(): Collection
    {
        if ($this->department_id === '') {
            return new Collection;
        }

        return Municipality::query()->where('department_id', $this->department_id)->orderBy('name')->get();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function zones(): array
    {
        return Zone::options();
    }

    public function render(): View
    {
        return $this->view()->title($this->project === null ? __('New project') : __('Edit project'));
    }

    /**
     * @return list<int>
     */
    private function markedAmenityIds(): array
    {
        return array_values(array_unique(array_map(intval(...), $this->amenityIds)));
    }

    /**
     * The marked amenities in the project's order: the ones it had keep
     * their order, new ones follow in the catalog's order, and any other id
     * goes last so that SetProjectAmenities rejects it.
     *
     * @return list<array{amenity_id: int, status: string}>
     */
    private function amenityChoices(): array
    {
        $marked = $this->markedAmenityIds();
        $current = $this->project?->amenities()->pluck('amenities.id')->all() ?? [];
        $kept = array_values(array_intersect($current, $marked));
        $added = array_values(array_diff(array_intersect($this->amenityCatalog->modelKeys(), $marked), $kept));
        $ordered = array_merge($kept, $added);
        $ordered = array_merge($ordered, array_values(array_diff($marked, $ordered)));

        return array_map(fn (int $id): array => [
            'amenity_id' => $id,
            'status' => $this->amenityStatuses[$id] ?? AmenityStatus::Ready->value,
        ], $ordered);
    }

    private function fillFrom(Project $project): void
    {
        $municipality = $project->municipality;

        $this->name = $project->name;
        $this->country_id = (string) $municipality?->department->country_id;
        $this->department_id = (string) $municipality?->department_id;
        $this->municipality_id = (string) $project->municipality_id;
        $this->zone = (string) $project->zone?->value;
        $this->description = (string) $project->description;
        $this->reservation_amount = $project->reservation_amount === null ? '' : MoneyInput::format($project->reservation_amount);
        $this->down_payment_percent = (string) $project->down_payment_percent;
        $this->down_payment_installments = (string) $project->down_payment_installments;
        $this->balance_installments = (string) $project->balance_installments;
        $this->reference_price_per_m2 = $project->reference_price_per_m2 === null ? '' : MoneyInput::format($project->reference_price_per_m2);

        foreach ($project->amenities as $amenity) {
            $this->amenityIds[] = (string) $amenity->id;
            $this->amenityStatuses[$amenity->id] = $amenity->pivot?->status->value ?? AmenityStatus::Ready->value;
        }
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ $project === null ? __('New project') : __('Edit project') }}</flux:heading>
        @if ($project?->isPublished())
            <flux:subheading>{{ __('This project is published: location, zone and financing cannot be left empty.') }}</flux:subheading>
        @endif
    </div>

    <form wire:submit="save" class="space-y-10">
        <div class="space-y-6">
            <flux:input wire:model="name" :label="__('Name')" required />

            <flux:select wire:model="zone" :label="__('Zone')" :placeholder="__('Choose a zone')" required>
                @foreach ($this->zones as $value => $label)
                    <flux:select.option :value="$value" wire:key="zone-{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:textarea
                wire:model="description"
                :label="__('Description')"
                :description:trailing="__('Every line break is kept. You can use **bold** and lists with dashes.')"
                rows="6"
            />
        </div>

        <div class="space-y-6">
            <flux:heading size="lg">{{ __('Location') }}</flux:heading>

            @if ($this->countries->count() > 1)
                <flux:select wire:model.live="country_id" :label="__('Country')" :placeholder="__('Choose a country')" data-test="country-select">
                    @foreach ($this->countries as $country)
                        <flux:select.option :value="$country->id" wire:key="country-{{ $country->id }}">{{ $country->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:select wire:model.live="department_id" :label="__('Department')" :placeholder="__('Choose a department')">
                    @foreach ($this->departments as $department)
                        <flux:select.option :value="$department->id" wire:key="department-{{ $department->id }}">{{ $department->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select
                    wire:model="municipality_id"
                    wire:key="municipalities-of-{{ $department_id }}"
                    :label="__('Municipality')"
                    :placeholder="__('Choose a municipality')"
                    :disabled="$department_id === ''"
                    required
                >
                    @foreach ($this->municipalities as $municipality)
                        <flux:select.option :value="$municipality->id" wire:key="municipality-{{ $municipality->id }}">{{ $municipality->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="space-y-6" data-test="amenities-fields">
            <div>
                <flux:heading size="lg">{{ __('Amenities') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Mark the amenities of the project and the status of each one. Their order is set on the project page, in "Choose amenities".') }}</flux:text>
            </div>

            @php($markedIds = array_map(intval(...), $amenityIds))

            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($this->amenityCatalog as $amenity)
                    <div wire:key="amenity-{{ $amenity->id }}" class="flex flex-wrap items-center gap-2 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                        <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-2">
                            <input
                                type="checkbox"
                                wire:model.live="amenityIds"
                                value="{{ $amenity->id }}"
                                class="size-4 rounded border-zinc-300 accent-zinc-800 dark:accent-white"
                                data-test="amenity-checkbox-{{ $amenity->id }}"
                            />
                            <flux:icon :icon="$amenity->icon->value" class="size-5 shrink-0 text-zinc-600 dark:text-zinc-300" />
                            <span class="truncate text-sm text-zinc-800 dark:text-white">{{ $amenity->name }}</span>
                            @unless ($amenity->is_active)
                                <flux:badge size="sm" color="zinc">{{ __('Inactive amenity') }}</flux:badge>
                            @endunless
                        </label>

                        @if (in_array($amenity->id, $markedIds, true))
                            <flux:select
                                wire:model="amenityStatuses.{{ $amenity->id }}"
                                size="sm"
                                class="w-44"
                                :aria-label="__('Status of :name', ['name' => $amenity->name])"
                                data-test="amenity-status-{{ $amenity->id }}"
                            >
                                @foreach (AmenityStatus::options() as $value => $label)
                                    <flux:select.option :value="$value" wire:key="status-{{ $amenity->id }}-{{ $value }}">{{ $label }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                    </div>
                @endforeach
            </div>

            @php($amenitiesError = $errors->first('amenities') ?: $errors->first('amenities.*'))
            @if ($amenitiesError !== '')
                <flux:callout variant="danger" icon="exclamation-triangle" :heading="$amenitiesError" data-test="amenities-error" />
            @endif

            @can('create', Amenity::class)
                <flux:button size="sm" variant="ghost" icon="plus" wire:click="startAddingAmenity" data-test="add-amenity-to-catalog-button">{{ __('Not on the list? Add an amenity') }}</flux:button>
            @else
                <flux:text data-test="ask-for-amenity">{{ __('Missing an amenity? Ask an administrator to add it.') }}</flux:text>
            @endcan
        </div>

        <div class="space-y-6" data-test="sale-terms">
            <div>
                <flux:heading size="lg">{{ __('Price and sale terms') }}</flux:heading>
                <flux:text class="mt-1">{{ __('The same for every unit of the project; the payment plan is calculated on each unit. A draft may leave them empty; they are required to publish.') }}</flux:text>
            </div>

            {{-- Each field spans four rows of a shared subgrid (label, input, error, help), so inputs line up across
                 both columns even when a label wraps or only one side has a help text. --}}
            <div class="grid gap-x-6 sm:grid-cols-2" data-test="financing-fields">
                <flux:input.group
                    name="reference_price_per_m2"
                    field:class="grid! grid-rows-subgrid row-span-4 mb-6 [&>[data-flux-label]]:self-end"
                    :label="__('Reference value per m²')"
                    :description:trailing="$this->canManageInternalRules
                        ? __('New units take it unless you write another value. Changing it does not change the price of existing units.')
                        : __('Only administrators change it.')"
                >
                    <flux:input.group.prefix>$</flux:input.group.prefix>
                    @if ($this->canManageInternalRules)
                        <flux:input wire:model="reference_price_per_m2" mask:dynamic="$money($input, ',', '.', 0)" inputmode="numeric" data-test="reference-price-input" />
                    @else
                        <flux:input :value="$reference_price_per_m2" readonly data-test="reference-price-input" />
                    @endif
                </flux:input.group>

                <flux:input.group
                    name="reservation_amount"
                    field:class="grid! grid-rows-subgrid row-span-4 mb-6 [&>[data-flux-label]]:self-end"
                    :label="__('Reservation amount')"
                    :description:trailing="__('It is deducted from the down payment.')"
                >
                    <flux:input.group.prefix>$</flux:input.group.prefix>
                    <flux:input wire:model="reservation_amount" mask:dynamic="$money($input, ',', '.', 0)" inputmode="numeric" />
                </flux:input.group>

                <flux:input.group
                    name="down_payment_percent"
                    field:class="grid! grid-rows-subgrid row-span-4 mb-6 [&>[data-flux-label]]:self-end"
                    :label="__('Down payment (%)')"
                >
                    <flux:input
                        wire:model="down_payment_percent"
                        type="number"
                        min="1"
                        max="100"
                        x-on:input="if (Number($el.value) > 100) { $el.value = 100 }"
                    />
                    <flux:input.group.suffix>%</flux:input.group.suffix>
                </flux:input.group>

                <flux:input wire:model="down_payment_installments" field:class="grid! grid-rows-subgrid row-span-4 mb-6 [&>[data-flux-label]]:self-end" :label="__('Number of down payment installments')" :description:trailing="__('1 = a single payment')" type="number" min="1" max="120" />
                <flux:input wire:model="balance_installments" field:class="grid! grid-rows-subgrid row-span-4 mb-6 [&>[data-flux-label]]:self-end" :label="__('Number of balance installments')" :description:trailing="__('For example, 48 = 4 years')" type="number" min="1" max="360" />
            </div>
        </div>

        @if ($this->canManageInternalRules)
            <div class="space-y-6" data-test="internal-rules">
                <div>
                    <flux:heading size="lg">{{ __('Internal rules (administrators only)') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Only administrators see these rules. They never appear on the public site.') }}</flux:text>
                </div>

                <flux:input
                    wire:model="reservation_days"
                    :label="__('Reservation validity (days)')"
                    :description:trailing="__('Days the lot stays reserved. When they run out, it becomes available again.')"
                    type="number"
                    min="1"
                    max="60"
                    class="max-w-xs"
                    required
                />
            </div>
        @endif

        <div class="flex justify-end gap-2">
            <flux:button
                variant="ghost"
                :href="$project === null ? route('projects.index') : route('projects.show', $project)"
                wire:navigate
            >{{ __('Cancel') }}</flux:button>
            <flux:button type="submit" variant="primary" data-test="save-project-button">{{ __('Save') }}</flux:button>
        </div>
    </form>

    @can('create', Amenity::class)
        <flux:modal name="new-amenity" class="md:w-[32rem]">
            <form wire:submit="addAmenity" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Add an amenity to the catalog') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('If one with that name already exists, it is marked instead of creating another.') }}</flux:text>
                </div>

                <flux:input wire:model="newAmenityName" :label="__('Name')" maxlength="60" required />

                <x-amenities.icon-picker model="newAmenityIcon" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="save-new-amenity-button">{{ __('Add and mark') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</section>
