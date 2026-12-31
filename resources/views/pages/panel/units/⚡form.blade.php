<?php

use App\Actions\Units\CreateUnit;
use App\Actions\Units\UnitInput;
use App\Actions\Units\UpdateUnit;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use App\Support\AreaInput;
use App\Support\Format;
use App\Support\MoneyInput;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
 * Create a unit (administrators) or edit one. Administrators change every
 * field while the unit is not sold; a change of code, type, area or value
 * per m² needs a note and goes to the history. Editors only change the
 * description. The price is never typed: it is area × value per m², rounded
 * to the thousand, and the form previews it.
 */
new class extends Component {
    /** Set while creating. */
    public ?Project $project = null;

    /** Set while editing. */
    public ?Unit $unit = null;

    public string $code = '';

    public string $type = '';

    public string $area_m2 = '';

    /** Empty while creating: the project's reference value. */
    public string $price_per_m2 = '';

    public string $status = 'available';

    public string $description = '';

    /** Why the code, type, area or value per m² changes (editing only). */
    public string $note = '';

    public function mount(?Project $project = null, ?Unit $unit = null): void
    {
        if ($unit?->exists) {
            $this->authorize('update', $unit);
            $this->unit = $unit;
            $this->project = $unit->project;
            $this->code = $unit->code;
            $this->type = $unit->type->value;
            $this->area_m2 = AreaInput::format($unit->areaHundredths());
            $this->price_per_m2 = MoneyInput::format($unit->price_per_m2);
            $this->status = $unit->status->value;
            $this->description = (string) $unit->description;
        } else {
            $this->authorize('create', Unit::class);
            $this->project = $project;
        }
    }

    public function save(CreateUnit $createUnit, UpdateUnit $updateUnit): void
    {
        $actor = Auth::user() ?? abort(403);

        if ($this->unit === null) {
            $this->authorize('create', Unit::class);
            $project = $this->project ?? abort(404);

            $unit = $createUnit->handle($project, [
                'code' => $this->code,
                'type' => $this->type,
                'area_m2' => $this->area_m2,
                'price_per_m2' => $this->price_per_m2,
                'status' => $this->status,
                'description' => $this->description,
            ], $actor);

            session()->flash('status', __('Unit created.'));
        } else {
            $this->authorize('update', $this->unit);
            $input = ['description' => $this->description];

            // Checked on every save, not trusted from what the form showed.
            if ($this->canChangeDetails()) {
                $input += [
                    'code' => $this->code,
                    'type' => $this->type,
                    'area_m2' => $this->area_m2,
                    'price_per_m2' => $this->price_per_m2,
                    'note' => $this->note,
                ];
            }

            $unit = $updateUnit->handle($this->unit, $input, $actor);

            session()->flash('status', __('Unit saved.'));
        }

        $this->redirectRoute('units.show', ['unit' => $unit], navigate: true);
    }

    #[Computed]
    public function canChangeDetails(): bool
    {
        return $this->unit === null || Gate::allows('changeDetails', $this->unit);
    }

    /**
     * The price for the area and value typed so far, or null while one is
     * missing or invalid.
     */
    #[Computed]
    public function price(): ?int
    {
        $project = $this->project ?? abort(404);
        $area = UnitInput::area($this->area_m2)['value'];
        $value = UnitInput::pricePerM2($this->price_per_m2, $project)['value'];

        if ($area === null || $value === null) {
            return null;
        }

        return UnitInput::price($area, $value)['value'];
    }

    public function render(): View
    {
        return $this->view()->title($this->unit === null ? __('New unit') : __('Edit unit :code', ['code' => $this->unit->code]));
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:breadcrumbs class="mb-2">
            <flux:breadcrumbs.item :href="route('projects.show', $project)" wire:navigate>{{ $project?->name }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item :href="route('units.index', $project)" wire:navigate>{{ __('Units') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ $unit === null ? __('New unit') : $unit->code }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
        <flux:heading size="xl" level="1">{{ $unit === null ? __('New unit') : __('Edit unit :code', ['code' => $unit->code]) }}</flux:heading>
        @if ($unit?->isSold())
            <flux:subheading>{{ __('This unit is sold: only its description can change.') }}</flux:subheading>
        @elseif (! $this->canChangeDetails)
            <flux:subheading>{{ __('Only administrators change the code, type, area and value per m².') }}</flux:subheading>
        @endif
    </div>

    <form wire:submit="save" class="space-y-8">
        @error('unit')
            <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
        @enderror

        @if ($this->canChangeDetails && ! $unit?->isSold())
            <div class="grid gap-6 sm:grid-cols-2" data-test="unit-details">
                <flux:input wire:model="code" :label="__('Code')" :description:trailing="__('Unique in the project, for example A-12.')" required />

                <flux:select wire:model="type" :label="__('Type')" :placeholder="__('Choose a type')" required>
                    @foreach (UnitType::options() as $value => $label)
                        <flux:select.option :value="$value" wire:key="type-{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model.live.debounce.400ms="area_m2" :label="__('Area (m²)')" :description:trailing="__('With a decimal comma, for example 212,35.')" inputmode="decimal" required />

                <flux:input.group
                    name="price_per_m2"
                    :label="__('Value per m²')"
                    :description:trailing="$project?->reference_price_per_m2 === null
                        ? __('The project has no reference value: write the value of this unit.')
                        : __('Reference of the project: :value. Write another value only for an exception, such as a corner lot.', ['value' => Format::money($project->reference_price_per_m2)])"
                >
                    <flux:input.group.prefix>$</flux:input.group.prefix>
                    <flux:input
                        wire:model.live.debounce.400ms="price_per_m2"
                        :placeholder="$project?->reference_price_per_m2 === null ? null : MoneyInput::format($project->reference_price_per_m2)"
                        mask:dynamic="$money($input, ',', '.', 0)"
                        inputmode="numeric"
                    />
                </flux:input.group>

                @if ($unit === null)
                    <flux:select wire:model="status" :label="__('Status')">
                        <flux:select.option :value="UnitStatus::Available->value">{{ UnitStatus::Available->label() }}</flux:select.option>
                        <flux:select.option :value="UnitStatus::Blocked->value">{{ UnitStatus::Blocked->label() }}</flux:select.option>
                    </flux:select>
                @endif

                <div class="sm:col-span-2 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" data-test="price-preview">
                    <flux:text size="sm">{{ __('Price (area × value per m², rounded to the thousand)') }}</flux:text>
                    <flux:heading size="lg">{{ $this->price === null ? '—' : Format::money($this->price) }}</flux:heading>
                </div>
            </div>
        @elseif ($unit !== null)
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                <div>
                    <dt><flux:text size="sm">{{ __('Type') }}</flux:text></dt>
                    <dd><flux:heading>{{ $unit->type->label() }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text size="sm">{{ __('Area') }}</flux:text></dt>
                    <dd><flux:heading>{{ Format::area($unit->area_m2) }}</flux:heading></dd>
                </div>
                <div>
                    <dt><flux:text size="sm">{{ __('Price') }}</flux:text></dt>
                    <dd><flux:heading>{{ Format::money($unit->price) }}</flux:heading></dd>
                </div>
            </dl>
        @endif

        <flux:textarea wire:model="description" :label="__('Description')" rows="4" />

        @if ($unit !== null && $this->canChangeDetails && ! $unit->isSold())
            <flux:textarea
                wire:model="note"
                :label="__('Reason for the change')"
                :description:trailing="__('Required if you change the code, type, area or value per m². It stays in the history.')"
                rows="2"
            />
        @endif

        <div class="flex justify-end gap-2">
            <flux:button
                variant="ghost"
                :href="$unit === null ? route('units.index', $project) : route('units.show', $unit)"
                wire:navigate
            >{{ __('Cancel') }}</flux:button>
            <flux:button type="submit" variant="primary" data-test="save-unit-button">{{ __('Save') }}</flux:button>
        </div>
    </form>
</section>
