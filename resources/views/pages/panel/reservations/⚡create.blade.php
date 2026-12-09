<?php

use App\Actions\Reservations\ReserveUnit;
use App\Enums\DocumentType;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use App\Support\Format;
use App\Support\InstallmentPlan;
use App\Support\MoneyInput;
use App\Support\ReservationDeadline;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * Reserve a unit for a client whose payment was received (advisors and
 * administrators; an administrator may reserve for an active advisor).
 * Before confirming, the page shows the plan that will be agreed: the
 * unit's price and the project's terms that ReserveUnit copies. If they
 * change before the confirmation, nothing is saved and the page shows the
 * new plan.
 *
 * ReserveUnit runs on its own, never inside a transaction of this page:
 * its first statements must be the unit's lock (see ReserveUnit).
 */
new class extends Component {
    public Unit $unit;

    /**
     * The terms of the plan on the screen, sent to ReserveUnit to compare.
     *
     * @var array{agreed_price: int, reservation_amount: int, down_payment_percent: int, down_payment_installments: int, balance_installments: int}
     */
    #[Locked]
    public array $shownTerms;

    public string $owner_id = '';

    public string $client_name = '';

    public string $client_document_type = 'cc';

    public string $client_document_number = '';

    public string $client_phone = '';

    public string $client_email = '';

    public bool $client_consent = false;

    public string $amount_received = '';

    public string $received_on = '';

    public function mount(Unit $unit): void
    {
        $this->authorize('create', Reservation::class);
        $this->unit = $unit;
        $this->shownTerms = ReserveUnit::termsFor($unit);
        $this->owner_id = (string) Auth::id();
        $this->amount_received = $unit->project->reservation_amount === null ? '' : MoneyInput::format((int) $unit->project->reservation_amount);
        $this->received_on = $this->today;
    }

    public function reserve(ReserveUnit $reserveUnit): void
    {
        $this->authorize('create', Reservation::class);
        $this->resetErrorBag();

        try {
            $reservation = $reserveUnit->handle($this->unit, [
                'owner_id' => $this->owner_id,
                'client_name' => $this->client_name,
                'client_document_type' => $this->client_document_type,
                'client_document_number' => $this->client_document_number,
                'client_phone' => $this->client_phone,
                'client_email' => $this->client_email,
                'client_consent' => $this->client_consent,
                'amount_received' => $this->amount_received,
                'received_on' => $this->received_on,
            ], Auth::user() ?? abort(403), $this->shownTerms);
        } catch (ValidationException $exception) {
            // Errors are set here instead of rethrown, so that the terms a new
            // attempt would copy (shown with the errors) stay for that attempt.
            $this->unit->refresh();
            $this->shownTerms = ReserveUnit::termsFor($this->unit);
            unset($this->blocker, $this->plan);
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        session()->flash('status', __('Reservation registered.'));
        $this->redirectRoute('reservations.show', $reservation, navigate: true);
    }

    /**
     * Why the unit cannot be reserved, or null when it can.
     */
    #[Computed]
    public function blocker(): ?string
    {
        if ($this->unit->status !== UnitStatus::Available) {
            return __('This unit cannot be reserved: it is :status.', ['status' => mb_strtolower($this->unit->status->label())]);
        }

        if ($this->unit->currentReservation()->exists()) {
            return __('This unit is already reserved.');
        }

        if (! $this->unit->project->hasCompleteSaleTerms()) {
            return __('The project does not have complete sale terms yet: it cannot be reserved.');
        }

        if ($this->plan === null) {
            return __('The project\'s reservation amount is not below this unit\'s price: review the project\'s terms.');
        }

        return null;
    }

    /**
     * The plan of the terms on the screen.
     */
    #[Computed]
    public function plan(): ?InstallmentPlan
    {
        try {
            return InstallmentPlan::for(...array_values($this->shownTerms));
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    #[Computed]
    public function deadline(): CarbonImmutable
    {
        return ReservationDeadline::for(now(), $this->unit->project->reservation_days);
    }

    /**
     * Active advisors an administrator may reserve for.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function advisors(): Collection
    {
        return User::query()
            ->where('role', Role::Advisor)
            ->whereNull('deactivated_at')
            ->whereKeyNot((int) Auth::id())
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function canReserveForAnother(): bool
    {
        return Gate::allows('reserveForAnother', Reservation::class);
    }

    /**
     * A warning, never a rule: the amount received may be below the
     * project's reservation amount.
     */
    #[Computed]
    public function amountBelowReservation(): bool
    {
        $amount = MoneyInput::parse(trim($this->amount_received));

        return $amount !== null && $amount > 0 && $amount < $this->shownTerms['reservation_amount'];
    }

    public function render(): View
    {
        return $this->view()->title(__('Reserve unit :code', ['code' => $this->unit->code]));
    }

    /**
     * Today in Bogotá: the latest payment date.
     */
    #[Computed]
    public function today(): string
    {
        return ReservationDeadline::localDate(now());
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div class="space-y-2">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="route('projects.show', $unit->project)" wire:navigate>{{ $unit->project->name }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item :href="route('units.show', $unit)" wire:navigate>{{ $unit->code }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ __('Reserve') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
        <flux:heading size="xl" level="1">{{ __('Reserve unit :code', ['code' => $unit->code]) }}</flux:heading>
        <flux:subheading>{{ __('Register the reservation once the client\'s payment is received.') }}</flux:subheading>
    </div>

    @if ($this->blocker !== null)
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="$this->blocker" data-test="reservation-blocker" />
        <flux:button :href="route('units.show', $unit)" wire:navigate>{{ __('Back to the unit') }}</flux:button>
    @else
        <form wire:submit="reserve" class="space-y-8">
            @error('unit')
                <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" data-test="reservation-error" />
            @enderror

            @if ($this->canReserveForAnother)
                <flux:select wire:model="owner_id" :label="__('Advisor')" :description:trailing="__('The reservation is registered on their behalf; the history records that you registered it.')" data-test="owner-select">
                    <flux:select.option :value="(string) auth()->id()">{{ __(':name (you)', ['name' => auth()->user()->name]) }}</flux:select.option>
                    @foreach ($this->advisors as $advisor)
                        <flux:select.option :value="(string) $advisor->id" wire:key="advisor-{{ $advisor->id }}">{{ $advisor->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <div class="space-y-4">
                <flux:heading size="lg">{{ __('Client') }}</flux:heading>
                <flux:text>{{ __('Personal data (Ley 1581): only the advisor of the reservation and the administrators will see it.') }}</flux:text>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="client_name" :label="__('Full name')" class="sm:col-span-2" required />

                    <flux:select wire:model="client_document_type" :label="__('Document type')">
                        @foreach (DocumentType::options() as $value => $label)
                            <flux:select.option :value="$value" wire:key="document-{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="client_document_number" :label="__('Document number')" required />

                    <flux:input.group name="client_phone" :label="__('Phone')">
                        <flux:input.group.prefix>+57</flux:input.group.prefix>
                        <flux:input wire:model="client_phone" inputmode="tel" required />
                    </flux:input.group>
                    <flux:input wire:model="client_email" type="email" :label="__('Email')" :badge="__('Optional')" />
                </div>

                <flux:checkbox
                    wire:model="client_consent"
                    :label="__('The client authorized the processing of their personal data to manage this reservation (Ley 1581 de 2012).')"
                    data-test="client-consent"
                />
            </div>

            <div class="space-y-4">
                <flux:heading size="lg">{{ __('Payment received') }}</flux:heading>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input.group name="amount_received" :label="__('Amount received')">
                        <flux:input.group.prefix>$</flux:input.group.prefix>
                        <flux:input wire:model.live.debounce.400ms="amount_received" mask:dynamic="$money($input, ',', '.', 0)" inputmode="numeric" required />
                    </flux:input.group>
                    <flux:input wire:model="received_on" type="date" :max="$this->today" :label="__('Payment date')" required />
                </div>

                @if ($this->amountBelowReservation)
                    <flux:callout variant="warning" icon="information-circle" data-test="amount-below-reservation"
                        :heading="__('The amount received is below the project\'s reservation amount (:amount). You can still register it.', ['amount' => Format::money($shownTerms['reservation_amount'])])" />
                @endif
            </div>

            <div class="space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" data-test="reservation-summary">
                <flux:heading size="lg">{{ __('Plan that will be agreed') }}</flux:heading>
                <flux:text>
                    {{ __('Agreed price: :price. Down payment of :percent%.', ['price' => Format::money($shownTerms['agreed_price']), 'percent' => $shownTerms['down_payment_percent']]) }}
                </flux:text>
                <x-installment-plan :plan="$this->plan" />
                <flux:text data-test="reservation-deadline">{{ __('It will stay reserved until :date.', ['date' => Format::date($this->deadline)]) }}</flux:text>
            </div>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="confirm-reservation-button">{{ __('Confirm reservation') }}</flux:button>
                <flux:button :href="route('units.show', $unit)" wire:navigate variant="ghost">{{ __('Cancel') }}</flux:button>
            </div>
        </form>
    @endif
</section>
