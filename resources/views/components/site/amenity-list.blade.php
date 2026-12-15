{{--
    A project's amenities in its order, as a grid of large icons, each with
    its name and its status in text (ready, under construction, planned).
    Amenities are what draws buyers the most, so the block goes right after
    the facts strip. A planned one is not built yet: it says so, and its
    icon has a dashed ring and no fill. The icons are leaf green on sand,
    never the primary blue, which stays for actions and prices.
--}}
@props(['amenities'])

@use('App\Enums\AmenityStatus')

<ul {{ $attributes->class('grid grid-cols-2 gap-x-4 gap-y-6 sm:grid-cols-3') }}>
    @foreach ($amenities as $amenity)
        @php($status = $amenity->pivot?->status)
        <li class="flex items-start gap-3" wire:key="amenity-{{ $amenity->id }}" data-test="amenity">
            <span @class([
                'flex size-14 shrink-0 items-center justify-center rounded-2xl text-leaf',
                'border-2 border-dashed border-field bg-white' => $status === AmenityStatus::Planned,
                'bg-sand' => $status !== AmenityStatus::Planned,
            ])>
                <flux:icon :icon="$amenity->icon->value" class="size-7" />
            </span>
            <span class="grid min-w-0 gap-0.5 pt-1">
                <span class="font-bold leading-snug text-night">{{ $amenity->name }}</span>
                @if ($status !== null)
                    <span @class([
                        'text-sm',
                        'font-bold text-leaf' => $status === AmenityStatus::Ready,
                        'text-muted' => $status !== AmenityStatus::Ready,
                    ])>{{ $status->label() }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
