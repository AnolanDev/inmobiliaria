{{-- The project's fixed sale terms: the same for every unit, without interest. --}}
@props(['project', 'availableUnits', 'lowestPrice'])

@use('App\Support\Format')

<section {{ $attributes->class('rounded-[20px] border border-line bg-white p-6') }} aria-labelledby="sale-terms" data-test="sale-terms">
    <h2 id="sale-terms" class="font-display text-2xl font-extrabold text-night">{{ __('Sale terms') }}</h2>

    <div class="mt-4 border-b border-line pb-4">
        @if ($availableUnits > 0 && $lowestPrice !== null)
            <p class="text-sm text-muted">{{ __('From') }}</p>
            <p class="font-display text-3xl font-extrabold text-dream">{{ Format::money($lowestPrice) }}</p>
            <p class="text-sm font-bold text-leaf">{{ trans_choice('{1} One unit available|[2,*] :count units available', $availableUnits) }}</p>
        @else
            <p class="font-bold text-muted">{{ __('No units available') }}</p>
        @endif
    </div>

    @if ($project->hasCompleteSaleTerms())
        <dl class="mt-4 grid gap-3">
            <div>
                <dt class="text-sm text-muted">{{ __('Reservation') }}</dt>
                <dd class="font-bold text-night">{{ Format::money((int) $project->reservation_amount) }}</dd>
            </div>
            <div>
                <dt class="text-sm text-muted">{{ __('Down payment') }}</dt>
                <dd class="font-bold text-night">
                    {{ trans_choice('{1} :percent % of the price, in a single payment|[2,*] :percent % of the price, in :count monthly installments', (int) $project->down_payment_installments, ['percent' => $project->down_payment_percent]) }}
                </dd>
            </div>
            <div>
                <dt class="text-sm text-muted">{{ __('Balance') }}</dt>
                <dd class="font-bold text-night">
                    {{ trans_choice('{1} In one payment, without interest|[2,*] In :count monthly installments, without interest', (int) $project->balance_installments) }}
                </dd>
            </div>
            @if ($project->reference_price_per_m2 !== null)
                <div>
                    <dt class="text-sm text-muted">{{ __('Value per m²') }}</dt>
                    <dd class="font-bold text-night">{{ Format::money($project->reference_price_per_m2) }}</dd>
                </div>
            @endif
        </dl>
        <p class="mt-4 text-sm text-muted">{{ __('The reservation is deducted from the down payment.') }}</p>
    @endif
</section>
