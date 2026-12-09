{{-- How long it takes to reach the project from each place, in the project's order. --}}
@props(['travelTimes'])

@use('App\Support\Format')

<ul {{ $attributes->class('grid gap-3 sm:grid-cols-2') }}>
    @foreach ($travelTimes as $travelTime)
        <li class="flex items-center justify-between gap-3 rounded-xl border border-line px-4 py-3" wire:key="travel-time-{{ $travelTime->id }}">
            <span class="font-bold text-night">{{ $travelTime->place }}</span>
            <span class="shrink-0 text-muted tabular-nums">{{ Format::duration($travelTime->minutes) }}</span>
        </li>
    @endforeach
</ul>
