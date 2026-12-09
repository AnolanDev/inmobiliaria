{{--
    The project's photos: the cover first, large, and thumbnails that show
    each photo in its place (Alpine, no library). Only the first photo loads
    at once; the others, when chosen.
--}}
@props(['project'])

@php
    $photos = $project->photos->sortByDesc('is_cover')->values();
@endphp

@if ($photos->isNotEmpty())
    <div x-data="{ active: 0 }" {{ $attributes->class('space-y-3') }} data-test="gallery">
        <div class="overflow-hidden rounded-[20px] border border-line bg-sand">
            @foreach ($photos as $photo)
                <img
                    src="{{ $photo->webUrl() }}"
                    width="{{ $photo->width }}"
                    height="{{ $photo->height }}"
                    alt="{{ $photo->alt !== '' ? $photo->alt : $project->name }}"
                    @if ($loop->first) fetchpriority="high" @else loading="lazy" style="display: none" @endif
                    decoding="async"
                    x-show="active === {{ $loop->index }}"
                    class="aspect-[3/2] h-auto w-full object-cover"
                    wire:key="photo-{{ $photo->id }}"
                >
            @endforeach
        </div>

        @if ($photos->count() > 1)
            <ul class="flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('Photos') }}">
                @foreach ($photos as $photo)
                    <li class="shrink-0" wire:key="thumb-{{ $photo->id }}">
                        <button
                            type="button"
                            x-on:click="active = {{ $loop->index }}"
                            x-bind:aria-current="active === {{ $loop->index }}"
                            x-bind:class="active === {{ $loop->index }} ? 'ring-[3px] ring-dream' : 'ring-1 ring-line'"
                            class="block overflow-hidden rounded-xl focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout"
                            aria-label="{{ __('Show photo :number of :total', ['number' => $loop->iteration, 'total' => $photos->count()]) }}"
                        >
                            <img src="{{ $photo->thumbUrl() }}" alt="" width="96" height="64" loading="lazy" decoding="async" class="h-16 w-24 object-cover">
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
