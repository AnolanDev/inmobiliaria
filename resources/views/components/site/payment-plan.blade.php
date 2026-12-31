{{--
    A unit's payment plan (App\Support\InstallmentPlan with the project's
    fixed terms): the proportion bar, the three steps and the month-by-month
    schedule folded below (relative months, never calendar dates). Only
    for available units.

    The bar has three stretches: the reservation, the rest of the down
    payment and the balance. Their widths are InstallmentPlan::shares(), in
    hundredths of a percent that add up to exactly 100 %; a stretch with
    nothing to pay is left out. Screen readers get the same proportions in
    text; the steps below, with the same color, say each amount and its
    months.
--}}
@props(['plan', 'percent'])

@use('App\Support\Format')

@php
    $shares = $plan->shares();
    $downPaymentCount = count($plan->downPaymentInstallments);
    $balanceCount = count($plan->balanceInstallments);
    $percentText = fn (int $share): string => str_replace('.', ',', rtrim(rtrim(number_format($share / 100, $share < 100 ? 2 : 1, '.', ''), '0'), '.')).' %';
    $monthsText = fn (int $from, int $to): string => $from === $to
        ? __('Month :number', ['number' => $from])
        : __('Months :from to :to', ['from' => $from, 'to' => $to]);
    $stretches = array_filter([
        'reservation' => [__('Reservation'), 'bg-night'],
        'downPayment' => [__('Rest of the down payment'), 'bg-leaf'],
        'balance' => [__('Balance'), 'bg-sprout'],
    ], fn (string $stretch): bool => $shares[$stretch] > 0, ARRAY_FILTER_USE_KEY);
    $barLabel = __('Share of the price: :stretches.', [
        'stretches' => collect($stretches)->map(fn (array $stretch, string $key): string => $stretch[0].' '.$percentText($shares[$key]))->implode(', '),
    ]);
@endphp

<section {{ $attributes->class('grid gap-6') }} aria-labelledby="payment-plan" data-test="payment-plan">
    <h2 id="payment-plan" class="font-display text-3xl font-black text-night">{{ __('Your payment plan') }}</h2>

    <div class="flex h-4 gap-0.5 overflow-hidden rounded-full" role="img" aria-label="{{ $barLabel }}" data-test="plan-bar">
        @foreach ($stretches as $key => [$label, $color])
            <span class="block h-full min-w-1.5 basis-0 {{ $color }}" style="flex-grow: {{ $shares[$key] }}" data-share="{{ $shares[$key] }}" data-test="plan-bar-{{ $key }}"></span>
        @endforeach
    </div>

    <ol class="grid gap-5">
        <li class="flex gap-4 border-t border-line pt-5">
            <span class="mt-1.5 size-3 shrink-0 rounded-full bg-night" aria-hidden="true"></span>
            <div>
                <h3 class="font-bold text-night"><span class="sr-only">{{ __('Step :number:', ['number' => 1]) }}</span> {{ __('Reservation') }}</h3>
                <p class="font-display text-2xl font-extrabold text-dream" data-test="plan-reservation">{{ Format::money($plan->reservation) }}</p>
                <p class="text-sm text-muted">{{ __('When reserving') }}</p>
            </div>
        </li>
        <li class="flex gap-4 border-t border-line pt-5">
            <span class="mt-1.5 size-3 shrink-0 rounded-full bg-leaf" aria-hidden="true"></span>
            <div>
                <h3 class="font-bold text-night"><span class="sr-only">{{ __('Step :number:', ['number' => 2]) }}</span> {{ __('Down payment of :percent %: :amount', ['percent' => $percent, 'amount' => Format::money($plan->downPayment)]) }}</h3>
                @if ($plan->reservationCoversDownPayment())
                    <p class="font-display text-xl font-extrabold text-dream" data-test="plan-down-payment">{{ __('Covered by the reservation') }}</p>
                @else
                    <p class="font-display text-xl font-extrabold text-dream" data-test="plan-down-payment">{{ Format::installments($plan->downPaymentInstallments) }}</p>
                    <p class="text-sm text-muted" data-test="plan-down-payment-months">{{ $monthsText(1, $downPaymentCount) }} · {{ __('Monthly, after deducting the reservation.') }}</p>
                @endif
            </div>
        </li>
        <li class="flex gap-4 border-t border-line pt-5">
            <span class="mt-1.5 size-3 shrink-0 rounded-full bg-sprout" aria-hidden="true"></span>
            <div>
                <h3 class="font-bold text-night"><span class="sr-only">{{ __('Step :number:', ['number' => 3]) }}</span> {{ __('Balance without interest: :amount', ['amount' => Format::money($plan->balance)]) }}</h3>
                @if ($plan->balanceInstallments === [])
                    <p class="font-display text-xl font-extrabold text-dream" data-test="plan-balance-installments">{{ __('No balance') }}</p>
                @else
                    <p class="font-display text-xl font-extrabold text-dream" data-test="plan-balance-installments">{{ Format::installments($plan->balanceInstallments) }}</p>
                    <p class="text-sm text-muted" data-test="plan-balance-months">{{ $monthsText($downPaymentCount + 1, $downPaymentCount + $balanceCount) }} · {{ __('Monthly, after the down payment.') }}</p>
                @endif
            </div>
        </li>
    </ol>

    @php($schedule = $plan->schedule())

    <details class="group border-y border-line" data-test="payment-schedule">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 py-4 font-bold text-dream [&::-webkit-details-marker]:hidden">
            {{ __('See the month-by-month schedule') }}
            <span class="transition-transform group-open:rotate-180 motion-reduce:transition-none" aria-hidden="true">▾</span>
        </summary>

        <div class="overflow-x-auto border-t border-line pb-4">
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

    <p class="text-sm text-muted">{{ __('Information only, subject to availability. It is not a promise of sale.') }}</p>
</section>
