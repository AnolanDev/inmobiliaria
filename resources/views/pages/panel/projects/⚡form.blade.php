<?php

use App\Actions\Projects\SaveProject;
use App\Enums\Zone;
use App\Models\Country;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
 * Create and edit a project (administrators and editors). Location is chosen
 * country → department → municipality; the country select only appears when
 * there is more than one country. Only the municipality is stored, and it is
 * required (only imported drafts may lack it until someone edits them).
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

    public string $min_down_payment_percent = '';

    public string $max_down_payment_installments = '';

    public string $max_balance_installments = '';

    public string $reservation_days = '';

    public function mount(?Project $project = null): void
    {
        if ($project === null) {
            $this->authorize('create', Project::class);
            $this->reservation_days = (string) Project::DEFAULT_RESERVATION_DAYS;
        } else {
            $this->authorize('update', $project);
            $this->project = $project;
            $this->fillFrom($project);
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

        $project = $saveProject->handle($this->project, [
            'name' => $this->name,
            'municipality_id' => $this->municipality_id,
            'zone' => $this->zone,
            'description' => $this->description,
            'reservation_amount' => $this->reservation_amount,
            'min_down_payment_percent' => $this->min_down_payment_percent,
            'max_down_payment_installments' => $this->max_down_payment_installments,
            'max_balance_installments' => $this->max_balance_installments,
            'reservation_days' => $this->reservation_days,
        ]);

        session()->flash('status', __('Project saved.'));

        $this->redirectRoute('projects.show', ['project' => $project], navigate: true);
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
        $this->reservation_amount = $project->reservation_amount === null
            ? ''
            : number_format($project->reservation_amount, 0, ',', '.');
        $this->min_down_payment_percent = (string) $project->min_down_payment_percent;
        $this->max_down_payment_installments = (string) $project->max_down_payment_installments;
        $this->max_balance_installments = (string) $project->max_balance_installments;
        $this->reservation_days = (string) $project->reservation_days;
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ $project === null ? __('New project') : __('Edit project') }}</flux:heading>
        @if ($project?->isPublished())
            <flux:subheading>{{ __('This project is published: location, zone and financing cannot be left empty.') }}</flux:subheading>
        @endif
    </div>

    <form wire:submit="save" class="space-y-8">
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
                :description:trailing="__('You can use Markdown: **bold**, *italics*, lists and links. HTML is removed.')"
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

        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Financing') }}</flux:heading>
                <flux:text class="mt-1">{{ __('A draft may leave these empty; they are required to publish.') }}</flux:text>
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="reservation_amount" :label="__('Reservation amount')" :description:trailing="__('Whole pesos, for example 5.000.000.')" inputmode="numeric" />
                <flux:input wire:model="reservation_days" :label="__('Days to pay the reservation')" type="number" min="1" max="60" required />
                <flux:input wire:model="min_down_payment_percent" :label="__('Minimum down payment (%)')" type="number" min="0" max="100" />
                <flux:input wire:model="max_down_payment_installments" :label="__('Maximum down payment installments')" :description:trailing="__('1 means a single payment.')" type="number" min="1" max="120" />
                <flux:input wire:model="max_balance_installments" :label="__('Maximum balance installments')" type="number" min="1" max="360" />
            </div>
        </div>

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
