{{--
    A project in the catalog. Expects the aggregates of the catalog query:
    available_units and lowest_price (units for sale now, within the unit
    filters) and smallest_area, largest_area and units_not_lots (every unit
    for sale).
--}}
@props([
    'project',
    'eager' => false,
])

@use('App\Support\Format')

@php
    $cover = $project->cover;
    $thumbWidth = config()->integer('media.photos.thumb_width');
    $amenities = $project->amenities->filter(fn ($amenity) => $amenity->pivot->status->countsForFilter())->values();
    $available = (int) $project->available_units;
    $lotSizes = Format::lotSizes(
        $project->smallest_area === null ? null : (string) $project->smallest_area,
        $project->largest_area === null ? null : (string) $project->largest_area,
        (int) $project->units_not_lots === 0,
    );
@endphp

<article data-test="project-card" {{ $attributes->class('relative flex flex-col overflow-hidden rounded-[20px] border border-line bg-white transition hover:border-dream focus-within:ring-[3px] focus-within:ring-sprout') }}>
    @if ($cover !== null)
        <img
            src="{{ $cover->thumbUrl() }}"
            @if ($cover->width > $thumbWidth)
                srcset="{{ $cover->thumbUrl() }} {{ $thumbWidth }}w, {{ $cover->webUrl() }} {{ $cover->width }}w"
                sizes="(min-width: 1024px) 384px, (min-width: 640px) 50vw, 100vw"
            @endif
            width="{{ $cover->width }}"
            height="{{ $cover->height }}"
            alt="{{ $cover->alt !== '' ? $cover->alt : $project->name }}"
            @if ($eager) fetchpriority="high" @else loading="lazy" @endif
            decoding="async"
            class="aspect-[4/3] h-auto w-full bg-sand object-cover"
        >
    @else
        <div class="aspect-[4/3] w-full bg-sand"></div>
    @endif

    <div class="flex flex-1 flex-col gap-3 p-5">
        @if ($project->zone !== null)
            <x-site.label class="text-leaf">{{ $project->zone->label() }}</x-site.label>
        @endif

        <h3 class="font-display text-xl leading-tight font-extrabold text-night">
            {{-- The whole card opens the project page. --}}
            <a href="{{ route('site.project', $project->slug) }}" class="no-underline after:absolute after:inset-0 focus:outline-none">{{ $project->name }}</a>
        </h3>

        @if ($project->municipality !== null)
            <p class="text-muted">{{ $project->municipality->name }}, {{ $project->municipality->department->name }}</p>
        @endif

        @if ($lotSizes !== '')
            <p class="text-sm font-bold text-night" data-test="card-lot-sizes">{{ $lotSizes }}</p>
        @endif

        @if ($project->summary !== null)
            <p class="line-clamp-3 text-sm text-muted">{{ $project->summary }}</p>
        @endif

        @if ($amenities->isNotEmpty())
            <ul class="flex flex-wrap gap-x-4 gap-y-2 text-sm text-muted">
                @foreach ($amenities->take(3) as $amenity)
                    <li class="flex items-center gap-1.5" wire:key="amenity-{{ $project->id }}-{{ $amenity->id }}">
                        <flux:icon :icon="$amenity->icon->value" variant="mini" class="text-leaf" />
                        {{ $amenity->name }}
                    </li>
                @endforeach
                @if ($amenities->count() > 3)
                    <li>{{ __('+:count more', ['count' => $amenities->count() - 3]) }}</li>
                @endif
            </ul>
        @endif

        <div class="mt-auto border-t border-line pt-4">
            @if ($available > 0)
                <p class="text-sm text-muted">{{ __('From') }}</p>
                <p class="font-display text-2xl font-extrabold text-dream">{{ Format::money((int) $project->lowest_price) }}</p>
                <p class="text-sm font-bold text-leaf">{{ trans_choice('{1} One unit available|[2,*] :count units available', $available) }}</p>
            @else
                <p class="font-bold text-muted">{{ __('No units available') }}</p>
            @endif
        </div>
    </div>
</article>
