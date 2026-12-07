<?php

use App\Actions\Units\ChangeUnitStatus;
use App\Actions\Units\ResetUnitPricePerM2;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use App\Models\UnitPriceChange;
use App\Support\Format;
use App\Support\InstallmentPlan;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
 * A unit with its payment plan (calculated from its price and the project's
 * sale terms; not for sold units) and its history (status, price and
 * corrections, newest first).
 * Every role may view. Administrators block, unblock and sell directly,
 * always with a note, and may return a custom value per m² to the project's
 * reference. Units are never deleted: one created by mistake is blocked
 * with the note "Creada por error".
 */
new class extends Component {
    public Unit $unit;

    /** The status the person is looking at: a change from another one is refused. */
    public string $shownStatus = '';

    public string $targetStatus = '';

    public string $note = '';

    public function mount(Unit $unit): void
    {
        $this->authorize('view', $unit);
        $this->unit = $unit;
        $this->shownStatus = $unit->status->value;
    }

    public function startStatusChange(string $target): void
    {
        $this->authorize('changeStatus', $this->unit);

        $this->targetStatus = UnitStatus::tryFrom($target)?->value ?? abort(404);
        $this->note = '';
        $this->resetErrorBag();
        Flux::modal('change-status')->show();
    }

    public function changeStatus(ChangeUnitStatus $changeUnitStatus): void
    {
        $this->authorize('changeStatus', $this->unit);

        $from = UnitStatus::tryFrom($this->shownStatus);
        $to = UnitStatus::tryFrom($this->targetStatus);

        if ($from === null || $to === null) {
            throw ValidationException::withMessages(['unit' => __('That change of status is not allowed.')]);
        }

        $changeUnitStatus->handle($this->unit, $from, $to, $this->note, Auth::user() ?? abort(403));

        $this->afterChange('change-status', match ($to) {
            UnitStatus::Blocked => __('Unit blocked.'),
            UnitStatus::Available => __('Unit unblocked.'),
            UnitStatus::Sold => __('Unit marked as sold.'),
        });
    }

    public function resetPricePerM2(ResetUnitPricePerM2 $resetUnitPricePerM2): void
    {
        $this->authorize('changeDetails', $this->unit);

        $resetUnitPricePerM2->handle($this->unit, $this->note, Auth::user() ?? abort(403));

        $this->afterChange('reset-price', __('The unit uses the reference value again.'));
    }

    /**
     * @return list<array{at: \DateTimeInterface, user: string, title: string, details: list<string>, note: string}>
     */
    #[Computed]
    public function history(): array
    {
        $entries = [];

        foreach ($this->unit->events()->with('user')->get() as $event) {
            $entries[] = [
                'at' => $event->occurred_at,
                'order' => $event->id,
                'user' => $event->user->name,
                'title' => $event->from_status === null
                    ? __('Created as :status', ['status' => $event->to_status->label()])
                    : __(':from → :to', ['from' => $event->from_status->label(), 'to' => $event->to_status->label()]),
                'details' => [],
                'note' => $event->note,
            ];
        }

        foreach ($this->unit->priceChanges()->with('user')->get() as $change) {
            $entries[] = [
                'at' => $change->occurred_at,
                'order' => $change->id,
                'user' => $change->user->name,
                'title' => match ($change->source) {
                    UnitPriceChange::SOURCE_CREATED, UnitPriceChange::SOURCE_CSV_IMPORT => __('First price: :price', ['price' => Format::money($change->price_after)]),
                    default => __('Price: :before → :after', ['before' => Format::money((int) $change->price_before), 'after' => Format::money($change->price_after)]),
                },
                'details' => self::priceDetails($change, $this->canSeeInternalRules),
                'note' => $change->note,
            ];
        }

        foreach ($this->unit->corrections()->with('user')->get() as $correction) {
            $entries[] = [
                'at' => $correction->occurred_at,
                'order' => $correction->id,
                'user' => $correction->user->name,
                'title' => $correction->field === 'code'
                    ? __('Code: :old → :new', ['old' => $correction->old_value, 'new' => $correction->new_value])
                    : __('Type: :old → :new', [
                        'old' => UnitType::tryFrom($correction->old_value)?->label() ?? $correction->old_value,
                        'new' => UnitType::tryFrom($correction->new_value)?->label() ?? $correction->new_value,
                    ]),
                'details' => [],
                'note' => $correction->note,
            ];
        }

        usort($entries, fn (array $a, array $b): int => [$b['at'], $b['order']] <=> [$a['at'], $a['order']]);

        return array_map(fn (array $entry): array => array_diff_key($entry, ['order' => true]), $entries);
    }

    /**
     * Whether a value per m² is custom or the reference tells the project's
     * reference value: an internal rule, only for administrators.
     */
    #[Computed]
    public function canSeeInternalRules(): bool
    {
        return Gate::allows('manageInternalRules', Project::class);
    }

    /**
     * The payment plan for this unit's price under the project's sale terms.
     * Null while the terms are incomplete or the reservation is not below
     * the price; sold units show no plan.
     */
    #[Computed]
    public function plan(): ?InstallmentPlan
    {
        return $this->unit->project->installmentPlanFor($this->unit->price);
    }

    #[Computed]
    public function canResetPricePerM2(): bool
    {
        return Gate::allows('changeDetails', $this->unit)
            && ! $this->unit->isSold()
            && $this->unit->price_per_m2_is_custom
            && $this->unit->project->reference_price_per_m2 !== null;
    }

    public function render(): View
    {
        return $this->view()->title(__('Unit :code', ['code' => $this->unit->code]));
    }

    private function afterChange(string $modal, string $message): void
    {
        $this->unit->refresh();
        $this->shownStatus = $this->unit->status->value;
        $this->note = '';
        unset($this->history, $this->canResetPricePerM2, $this->plan);

        Flux::modal($modal)->close();
        Flux::toast(variant: 'success', text: $message);
    }

    /**
     * @return list<string>
     */
    private static function priceDetails(UnitPriceChange $change, bool $showReference): array
    {
        $details = [];

        if ($change->area_m2_before !== null && $change->area_m2_before !== $change->area_m2_after) {
            $details[] = __('Area: :before → :after', ['before' => Format::area($change->area_m2_before), 'after' => Format::area($change->area_m2_after)]);
        } elseif ($change->area_m2_before === null) {
            $details[] = __('Area: :area', ['area' => Format::area($change->area_m2_after)]);
        }

        if ($change->price_per_m2_before !== null && $change->price_per_m2_before !== $change->price_per_m2_after) {
            $details[] = __('Value per m²: :before → :after', ['before' => Format::money($change->price_per_m2_before), 'after' => Format::money($change->price_per_m2_after)]);
        } elseif ($change->price_per_m2_before === null) {
            $details[] = __('Value per m²: :value', ['value' => Format::money($change->price_per_m2_after)]);
        }

        if ($showReference && $change->custom_before !== $change->custom_after) {
            $details[] = $change->custom_after ? __('Custom value per m²') : __('Reference value per m²');
        }

        return $details;
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-2">
            <flux:breadcrumbs>
                <flux:breadcrumbs.item :href="route('projects.show', $unit->project)" wire:navigate>{{ $unit->project->name }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item :href="route('units.index', $unit->project)" wire:navigate>{{ __('Units') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ $unit->code }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1">{{ __('Unit :code', ['code' => $unit->code]) }}</flux:heading>
            <flux:badge size="sm" :color="$unit->status->color()" data-test="unit-status">{{ $unit->status->label() }}</flux:badge>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('update', $unit)
                <flux:button icon="pencil-square" :href="route('units.edit', $unit)" wire:navigate data-test="edit-unit-button">{{ __('Edit') }}</flux:button>
            @endcan
            @can('changeStatus', $unit)
                @if ($unit->status === UnitStatus::Available)
                    <flux:button icon="lock-closed" wire:click="startStatusChange('blocked')" data-test="block-unit-button">{{ __('Block') }}</flux:button>
                    <flux:button icon="check-badge" wire:click="startStatusChange('sold')" data-test="sell-unit-button">{{ __('Mark as sold') }}</flux:button>
                @elseif ($unit->status === UnitStatus::Blocked)
                    <flux:button icon="lock-open" wire:click="startStatusChange('available')" data-test="unblock-unit-button">{{ __('Unblock') }}</flux:button>
                @endif
            @endcan
        </div>
    </div>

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
            <dt><flux:text size="sm">{{ __('Value per m²') }}</flux:text></dt>
            <dd>
                <flux:heading>
                    {{ Format::money($unit->price_per_m2) }}
                    @if ($unit->price_per_m2_is_custom && $this->canSeeInternalRules)
                        <flux:badge size="sm" color="blue" class="ms-1" data-test="custom-price-badge">{{ __('Custom') }}</flux:badge>
                    @endif
                </flux:heading>
                @if ($this->canResetPricePerM2)
                    <flux:modal.trigger name="reset-price">
                        <flux:button size="sm" variant="subtle" class="mt-1" data-test="reset-price-button">{{ __('Return to the reference value') }}</flux:button>
                    </flux:modal.trigger>
                @endif
            </dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Price') }}</flux:text></dt>
            <dd><flux:heading size="lg" data-test="unit-price">{{ Format::money($unit->price) }}</flux:heading></dd>
        </div>
    </dl>

    @if (filled($unit->description))
        <div>
            <flux:text size="sm">{{ __('Description') }}</flux:text>
            <flux:text class="mt-1 whitespace-pre-line">{{ $unit->description }}</flux:text>
        </div>
    @endif

    @unless ($unit->isSold())
        <flux:separator />

        <div class="space-y-4" data-test="payment-plan">
            <flux:heading size="lg">{{ __('Payment plan') }}</flux:heading>

            @if (! $unit->project->hasCompleteSaleTerms())
                <flux:text data-test="incomplete-sale-terms">{{ __('The project does not have complete sale terms yet.') }}</flux:text>
            @elseif ($this->plan === null)
                <flux:text>{{ __('The reservation of the project is not below the price of this unit.') }}</flux:text>
            @else
                @php($plan = $this->plan)
                @php($lastDownPayment = $plan->downPaymentInstallments === [] ? null : $plan->downPaymentInstallments[array_key_last($plan->downPaymentInstallments)])
                @php($lastBalance = $plan->balanceInstallments === [] ? null : $plan->balanceInstallments[array_key_last($plan->balanceInstallments)])
                <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt><flux:text size="sm">{{ __('Reservation') }}</flux:text></dt>
                        <dd><flux:heading data-test="plan-reservation">{{ Format::money($plan->reservation) }}</flux:heading></dd>
                    </div>
                    <div>
                        <dt><flux:text size="sm">{{ __('Each down payment installment') }}</flux:text></dt>
                        <dd data-test="plan-down-payment">
                            @if ($plan->reservationCoversDownPayment())
                                <flux:heading>{{ __('Covered by the reservation') }}</flux:heading>
                            @else
                                <flux:heading>{{ __(':count × :amount', ['count' => count($plan->downPaymentInstallments), 'amount' => Format::money($plan->downPaymentInstallments[0])]) }}</flux:heading>
                                @if ($lastDownPayment !== $plan->downPaymentInstallments[0])
                                    <flux:text size="sm">{{ __('The last one, :amount', ['amount' => Format::money((int) $lastDownPayment)]) }}</flux:text>
                                @endif
                            @endif
                            <flux:text size="sm">{{ __('Down payment of :amount, minus the reservation', ['amount' => Format::money($plan->downPayment)]) }}</flux:text>
                        </dd>
                    </div>
                    <div>
                        <dt><flux:text size="sm">{{ __('Balance to finance') }}</flux:text></dt>
                        <dd>
                            <flux:heading data-test="plan-balance">{{ Format::money($plan->balance) }}</flux:heading>
                            @if ($plan->reservationSurplus() > 0)
                                <flux:text size="sm">{{ __('Includes a discount of :amount: the part of the reservation beyond the down payment.', ['amount' => Format::money($plan->reservationSurplus())]) }}</flux:text>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt><flux:text size="sm">{{ __('Each balance installment') }}</flux:text></dt>
                        <dd data-test="plan-balance-installments">
                            @if ($plan->balanceInstallments === [])
                                <flux:heading>{{ __('No balance') }}</flux:heading>
                            @else
                                <flux:heading>{{ __(':count × :amount', ['count' => count($plan->balanceInstallments), 'amount' => Format::money($plan->balanceInstallments[0])]) }}</flux:heading>
                                @if ($lastBalance !== $plan->balanceInstallments[0])
                                    <flux:text size="sm">{{ __('The last one, :amount', ['amount' => Format::money((int) $lastBalance)]) }}</flux:text>
                                @endif
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt><flux:text size="sm">{{ __('Total months') }}</flux:text></dt>
                        <dd><flux:heading data-test="plan-months">{{ count($plan->schedule()) }}</flux:heading></dd>
                    </div>
                </dl>
            @endif
        </div>
    @endunless

    <flux:separator />

    <div class="space-y-4">
        <flux:heading size="lg">{{ __('History') }}</flux:heading>

        <ol class="space-y-4" data-test="unit-history">
            @foreach ($this->history as $entry)
                <li class="border-s-2 border-zinc-200 ps-4 dark:border-zinc-700" wire:key="history-{{ $loop->index }}">
                    <flux:heading>{{ $entry['title'] }}</flux:heading>
                    @foreach ($entry['details'] as $detail)
                        <flux:text size="sm">{{ $detail }}</flux:text>
                    @endforeach
                    <flux:text size="sm" class="mt-1 whitespace-pre-line">{{ $entry['note'] }}</flux:text>
                    <flux:text size="sm" class="text-zinc-500">{{ Format::dateTime($entry['at']) }} · {{ $entry['user'] }}</flux:text>
                </li>
            @endforeach
        </ol>
    </div>

    <flux:modal name="change-status" class="md:w-96">
        <form wire:submit="changeStatus" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    @switch($targetStatus)
                        @case('blocked') {{ __('Block unit :code', ['code' => $unit->code]) }} @break
                        @case('available') {{ __('Unblock unit :code', ['code' => $unit->code]) }} @break
                        @case('sold') {{ __('Mark unit :code as sold', ['code' => $unit->code]) }} @break
                    @endswitch
                </flux:heading>
                <flux:text class="mt-2">
                    @if ($targetStatus === 'sold')
                        {{ __('A sold unit no longer changes its code, type, area or price, and cannot go back to available.') }}
                    @elseif ($targetStatus === 'blocked')
                        {{ __('A blocked unit cannot be reserved. A unit created by mistake is blocked with the note "Creada por error".') }}
                    @endif
                </flux:text>
            </div>

            @error('unit')
                <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
            @enderror

            <flux:textarea wire:model="note" :label="__('Note')" :description:trailing="__('Required. It stays in the history.')" rows="3" required />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="confirm-status-button">{{ __('Confirm') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @if ($this->canResetPricePerM2)
        <flux:modal name="reset-price" class="md:w-96">
            <form wire:submit="resetPricePerM2" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Return to the reference value') }}</flux:heading>
                    <flux:text class="mt-2">
                        {{ __('The value per m² becomes :value and the price is recalculated.', ['value' => Format::money((int) $unit->project->reference_price_per_m2)]) }}
                    </flux:text>
                </div>

                @error('unit')
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                @enderror

                <flux:textarea wire:model="note" :label="__('Note')" :description:trailing="__('Required. It stays in the history.')" rows="3" required />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="confirm-reset-price-button">{{ __('Confirm') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</section>
