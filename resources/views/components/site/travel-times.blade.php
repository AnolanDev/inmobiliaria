{{-- How long it takes to reach the project from each place, in the project's order, between thin lines. --}}
@props(['travelTimes'])

@use('App\Support\Format')

<ul {{ $attributes->class('divide-y divide-line border-y border-line') }}>
    @foreach ($travelTimes as $travelTime)
        <li class="flex items-center justify-between gap-4 py-3" wire:key="travel-time-{{ $travelTime->id }}">
            <span class="flex items-center gap-3 font-bold text-night">
                <flux:icon.map-pin variant="mini" class="shrink-0 text-leaf" />
                {{ $travelTime->place }}
            </span>
            <span class="shrink-0 font-display font-extrabold text-night tabular-nums">{{ Format::duration($travelTime->minutes) }}</span>
        </li>
    @endforeach
</ul>
