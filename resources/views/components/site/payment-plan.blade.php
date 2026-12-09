{{--
    A unit's payment plan in three steps (App\Support\InstallmentPlan with
    the project's fixed terms), and its month-by-month schedule folded
    below: relative months, never calendar dates. Only for available units.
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

    @php
        $schedule = $plan->schedule();
        $downPaymentCount = count($plan->downPaymentInstallments);
        $balanceCount = count($plan->balanceInstallments);
    @endphp

    <details class="group mt-6 rounded-2xl border border-line" data-test="payment-schedule">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 font-bold text-dream [&::-webkit-details-marker]:hidden">
            {{ __('See the month-by-month schedule') }}
            <span class="transition-transform group-open:rotate-180 motion-reduce:transition-none" aria-hidden="true">▾</span>
        </summary>

        <div class="overflow-x-auto border-t border-line px-4 pb-4">
            <table class="w-full text-left text-sm">
                <caption class="py-3 text-left text-muted">{{ __('Exact dates are set when signing.') }}</caption>
                <thead>
                    <tr class="border-b border-line text-muted">
                        <th scope="col" class="py-2 pe-4 font-semibold">{{ __('Month') }}</th>
                        <th scope="col" class="py-2 pe-4 font-semibold">{{ __('Concept') }}</th>
                        <th scope="col" class="py-2 text-right font-semibold">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-b border-line">
                        <td class="py-2 pe-4 text-muted">{{ __('When reserving') }}</td>
                        <td class="py-2 pe-4 text-night">{{ __('Reservation') }}</td>
                        <td class="py-2 text-right font-semibold whitespace-nowrap text-night">{{ Format::money($plan->reservation) }}</td>
                    </tr>
                    @foreach ($schedule as $row)
                        <tr class="border-b border-line" data-test="schedule-row">
                            <td class="py-2 pe-4 text-muted">{{ __('Month :number', ['number' => $row['month']]) }}</td>
                            <td class="py-2 pe-4 text-night">
                                @if ($row['stretch'] === 'down_payment')
                                    {{ __('Down payment :number of :count', ['number' => $row['month'], 'count' => $downPaymentCount]) }}
                                @else
                                    {{ __('Balance :number of :count', ['number' => $row['month'] - $downPaymentCount, 'count' => $balanceCount]) }}
                                @endif
                            </td>
                            <td class="py-2 text-right font-semibold whitespace-nowrap text-night">{{ Format::money($row['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" colspan="2" class="pt-3 pe-4 font-bold text-night">{{ __('Total') }}</th>
                        <td class="pt-3 text-right font-display text-lg font-extrabold whitespace-nowrap text-dream" data-test="schedule-total">{{ Format::money($plan->reservation + array_sum(array_column($schedule, 'amount'))) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </details>

    <p class="mt-6 text-sm text-muted">{{ __('Information only, subject to availability. It is not a promise of sale.') }}</p>
</section>
