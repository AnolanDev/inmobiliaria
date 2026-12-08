@props(['plan'])
@use('App\Support\Format')

{{-- A payment plan (App\Support\InstallmentPlan): the unit page, the reservation form and a reservation's agreed terms. --}}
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
                <flux:heading>{{ Format::installments($plan->downPaymentInstallments) }}</flux:heading>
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
                <flux:heading>{{ Format::installments($plan->balanceInstallments) }}</flux:heading>
            @endif
        </dd>
    </div>
    <div>
        <dt><flux:text size="sm">{{ __('Total months') }}</flux:text></dt>
        <dd><flux:heading data-test="plan-months">{{ count($plan->schedule()) }}</flux:heading></dd>
    </div>
</dl>
