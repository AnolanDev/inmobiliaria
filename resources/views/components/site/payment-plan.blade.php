{{--
    A unit's payment plan in three steps (App\Support\InstallmentPlan with
    the project's fixed terms). Only for available units.
--}}
@props(['plan', 'percent'])

@use('App\Support\Format')

<section {{ $attributes->class('rounded-[20px] border border-line bg-white p-6') }} aria-labelledby="payment-plan" data-test="payment-plan">
    <h2 id="payment-plan" class="font-display text-2xl font-extrabold text-night">{{ __('Your payment plan') }}</h2>

    <ol class="mt-6 grid gap-6">
        <li class="flex gap-4">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-dream font-display font-black text-sprout" aria-hidden="true">1</span>
            <div>
                <h3 class="font-bold text-night"><span class="sr-only">{{ __('Step :number:', ['number' => 1]) }}</span> {{ __('Reservation') }}</h3>
                <p class="font-display text-2xl font-extrabold text-dream" data-test="plan-reservation">{{ Format::money($plan->reservation) }}</p>
            </div>
        </li>
        <li class="flex gap-4">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-dream font-display font-black text-sprout" aria-hidden="true">2</span>
            <div>
                <h3 class="font-bold text-night"><span class="sr-only">{{ __('Step :number:', ['number' => 2]) }}</span> {{ __('Down payment of :percent %: :amount', ['percent' => $percent, 'amount' => Format::money($plan->downPayment)]) }}</h3>
                @if ($plan->reservationCoversDownPayment())
                    <p class="font-display text-xl font-extrabold text-dream" data-test="plan-down-payment">{{ __('Covered by the reservation') }}</p>
                @else
                    <p class="font-display text-xl font-extrabold text-dream" data-test="plan-down-payment">{{ Format::installments($plan->downPaymentInstallments) }}</p>
                    <p class="text-sm text-muted">{{ __('Monthly, after deducting the reservation.') }}</p>
                @endif
            </div>
        </li>
        <li class="flex gap-4">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-dream font-display font-black text-sprout" aria-hidden="true">3</span>
            <div>
                <h3 class="font-bold text-night"><span class="sr-only">{{ __('Step :number:', ['number' => 3]) }}</span> {{ __('Balance without interest: :amount', ['amount' => Format::money($plan->balance)]) }}</h3>
                @if ($plan->balanceInstallments === [])
                    <p class="font-display text-xl font-extrabold text-dream" data-test="plan-balance-installments">{{ __('No balance') }}</p>
                @else
                    <p class="font-display text-xl font-extrabold text-dream" data-test="plan-balance-installments">{{ Format::installments($plan->balanceInstallments) }}</p>
                    <p class="text-sm text-muted">{{ __('Monthly, after the down payment.') }}</p>
                @endif
            </div>
        </li>
    </ol>

    <p class="mt-6 text-sm text-muted">{{ __('Information only, subject to availability. It is not a promise of sale.') }}</p>
</section>
