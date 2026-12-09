{{--
    A project's amenities in its order, each with its icon and its status in
    text. A planned one is not built yet: it says so and has a dashed border.
--}}
@props(['amenities'])

@use('App\Enums\AmenityStatus')

<ul {{ $attributes->class('grid gap-3 sm:grid-cols-2') }}>
    @foreach ($amenities as $amenity)
        @php($status = $amenity->pivot?->status)
        <li
            @class([
                'flex items-center gap-3 rounded-xl px-4 py-3',
                'border-2 border-dashed border-field' => $status === AmenityStatus::Planned,
                'border border-line' => $status !== AmenityStatus::Planned,
            ])
            wire:key="amenity-{{ $amenity->id }}"
        >
            <flux:icon :icon="$amenity->icon->value" class="shrink-0 text-leaf" />
            <span class="flex-1 font-bold text-night">{{ $amenity->name }}</span>
            @if ($status !== null)
                <span class="text-sm text-muted">{{ $status->label() }}</span>
            @endif
        </li>
    @endforeach
</ul>
