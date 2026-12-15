{{--
    A project card (home page and catalog), after design v2: no border, the
    4:3 photo that zooms in slightly on hover (not with reduced motion),
    zone · place, name, the highlighted amenities, summary, lot sizes and
    the price. Expects Project::withCardData(): available_units and
    lowest_price (units for sale now, within the catalog's unit filters)
    and smallest_area, largest_area and units_not_lots (every unit for
    sale).

    Amenities are what draws buyers the most: right under the name, as sand
    tags with icon and name, up to 4 (only ready or under construction),
    then "+N more". Never in the primary blue, which stays for actions and
    prices.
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
    $shownAmenities = 4;
    $available = (int) $project->available_units;
    $lotSizes = Format::lotSizes(
        $project->smallest_area === null ? null : (string) $project->smallest_area,
        $project->largest_area === null ? null : (string) $project->largest_area,
        (int) $project->units_not_lots === 0,
    );
    $municipality = $project->municipality === null ? null : $project->municipality->name.', '.$project->municipality->department->name;
    $place = collect([$project->zone?->label(), $municipality])->filter()->implode(' · ');
@endphp

<article data-test="project-card" {{ $attributes->class('group relative flex flex-col rounded-[20px] focus-within:ring-[3px] focus-within:ring-dream focus-within:ring-offset-4') }}>
    <div class="overflow-hidden rounded-[20px] bg-sand">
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
                class="aspect-[4/3] h-auto w-full object-cover transition duration-500 ease-out group-hover:scale-[1.04] motion-reduce:transition-none motion-reduce:group-hover:scale-100"
            >
        @else
            <div class="aspect-[4/3] w-full"></div>
        @endif
    </div>

    <div class="flex flex-1 flex-col gap-3 pt-5">
        @if ($place !== '')
            <x-site.label class="text-leaf">{{ $place }}</x-site.label>
        @endif

        <h3 class="font-display text-2xl leading-tight font-extrabold text-night">
            {{-- The whole card opens the project page. --}}
            <a href="{{ route('site.project', $project->slug) }}" class="no-underline after:absolute after:inset-0 focus:outline-none">{{ $project->name }}</a>
        </h3>

        @if ($amenities->isNotEmpty())
            <ul class="flex flex-wrap gap-2" aria-label="{{ __('Amenities') }}" data-test="card-amenities">
                @foreach ($amenities->take($shownAmenities) as $amenity)
                    <li class="inline-flex items-center gap-1.5 rounded-full bg-sand px-3 py-1.5 text-sm font-bold text-night" wire:key="amenity-{{ $project->id }}-{{ $amenity->id }}">
                        <flux:icon :icon="$amenity->icon->value" variant="mini" class="text-leaf" />
                        {{ $amenity->name }}
                    </li>
                @endforeach
                @if ($amenities->count() > $shownAmenities)
                    <li class="inline-flex items-center rounded-full bg-sand px-3 py-1.5 text-sm font-bold text-night" data-test="card-more-amenities">{{ __('+:count more', ['count' => $amenities->count() - $shownAmenities]) }}</li>
                @endif
            </ul>
        @endif

        @if ($project->summary !== null)
            <p class="line-clamp-2 text-muted" data-test="card-summary">{{ $project->summary }}</p>
        @endif

        @if ($lotSizes !== '')
            <p class="text-sm font-bold text-night" data-test="card-lot-sizes">{{ $lotSizes }}</p>
        @endif

        <div class="mt-auto flex flex-wrap items-end justify-between gap-x-4 gap-y-1 border-t border-line pt-4">
            @if ($available > 0)
                <p>
                    <span class="block text-sm text-muted">{{ __('From') }}</span>
                    <span class="block font-display text-2xl font-extrabold text-dream">{{ Format::money((int) $project->lowest_price) }}</span>
                </p>
                <p class="text-sm font-bold text-leaf">{{ trans_choice('{1} One unit available|[2,*] :count units available', $available) }}</p>
            @else
                <p class="font-bold text-muted">{{ __('No units available') }}</p>
            @endif
        </div>
    </div>
</article>
