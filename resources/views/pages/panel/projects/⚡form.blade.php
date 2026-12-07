<?php

use App\Actions\Projects\SaveProject;
use App\Enums\Zone;
use App\Models\Country;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\Project;
use App\Support\MoneyInput;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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

    public function save(SaveProject $saveProject): void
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

        $project = $saveProject->handle($this->project, $input);

        session()->flash('status', __('Project saved.'));

        $this->redirectRoute('projects.show', ['project' => $project], navigate: true);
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
</section>
