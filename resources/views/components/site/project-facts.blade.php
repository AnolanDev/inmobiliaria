{{--
    The facts strip of the project page: lot sizes, the lowest price, the
    units available, the first travel time (sort_order 1) and the deed.
    Each fact only with data; the price only with units for sale, and with
    none, "Sin unidades disponibles". Thin lines between facts, no boxes.
--}}
@props(['project', 'lotSizes', 'availableUnits', 'lowestPrice'])

@use('App\Support\Format')

@php
    $firstTravelTime = $project->travelTimes->first();
    $facts = array_filter([
        'lot-sizes' => $lotSizes !== '' ? [__('Lot sizes'), $lotSizes] : null,
        'lowest-price' => $availableUnits > 0 && $lowestPrice !== null ? [__('From'), Format::money($lowestPrice)] : null,
        'available' => [__('Available units'), $availableUnits > 0 ? trans_choice('{1} One unit|[2,*] :count units', $availableUnits) : __('No units available')],
        'travel-time' => $firstTravelTime === null ? null : [$firstTravelTime->place, Format::duration($firstTravelTime->minutes)],
        'deed' => $project->deedShortLabel() === null ? null : [__('Deed'), $project->deedShortLabel()],
    ]);
@endphp

@if ($facts !== [])
    <dl {{ $attributes->class('grid grid-cols-2 border-y border-line sm:flex sm:divide-x sm:divide-line') }} data-test="project-facts">
        @foreach ($facts as $key => [$label, $value])
            <div class="grid min-w-0 content-start gap-1 py-4 pe-4 sm:flex-1 sm:px-5 sm:first:ps-0 sm:last:pe-0 [&:nth-child(n+3)]:border-t [&:nth-child(n+3)]:border-line sm:[&:nth-child(n+3)]:border-t-0" data-test="fact-{{ $key }}">
                <dt class="font-label text-xs font-semibold tracking-[0.18em] text-muted uppercase">{{ $label }}</dt>
                <dd @class([
                    'font-display text-lg leading-tight font-extrabold sm:text-xl',
                    'text-dream' => $key === 'lowest-price',
                    'text-night' => $key !== 'lowest-price',
                ])>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
@endif
