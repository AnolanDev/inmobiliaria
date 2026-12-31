{{--
    The project's photos, cover first. Two layouts of the same gallery, so
    each screen keeps its reading order:
    - hero (phones and tablets): the cover across the whole width, before
      the sheet with the name; place it above the page's content.
    - mosaic (desktop): the cover large and 2 more photos beside it; place
      it after the page's header.
    Both open the photo viewer (x-site.photo-viewer) on a click, at the
    chosen photo, with "Ver las N fotos" while there is more than one.

    The cover goes with the same src, srcset and sizes in both layouts, so
    the browser downloads it once, with high priority; the side photos of
    the mosaic are lazy (on phones they are hidden, so never requested).
--}}
@props([
    'project',
    'layout' => 'mosaic',
])

@php
    $photos = $project->photos->sortByDesc('is_cover')->values();
    $total = $photos->count();
    $thumbWidth = config()->integer('media.photos.thumb_width');
    $coverSizes = '(min-width: 1024px) 66vw, 100vw';
@endphp

@if ($total > 0)
    @php($cover = $photos->first())

    @if ($layout === 'hero')
        <div x-data class="relative bg-sand lg:hidden" {{ $attributes }} data-test="gallery-hero">
            <button type="button" class="block w-full focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-inset focus-visible:ring-sprout" x-on:click="$dispatch('open-photo-viewer', 0)" aria-label="{{ __('Enlarge photo :number of :total', ['number' => 1, 'total' => $total]) }}">
                <img
                    src="{{ $cover->webUrl() }}"
                    @if ($cover->width > $thumbWidth)
                        srcset="{{ $cover->thumbUrl() }} {{ $thumbWidth }}w, {{ $cover->webUrl() }} {{ $cover->width }}w"
                        sizes="{{ $coverSizes }}"
                    @endif
                    width="{{ $cover->width }}"
                    height="{{ $cover->height }}"
                    alt="{{ $cover->alt !== '' ? $cover->alt : $project->name }}"
                    fetchpriority="high"
                    decoding="async"
                    class="aspect-[4/3] h-auto w-full object-cover sm:aspect-[16/9]"
                >
            </button>
            @if ($total > 1)
                <button type="button" class="absolute right-4 bottom-12 inline-flex min-h-11 items-center gap-2 rounded-full bg-white/95 px-4 text-sm font-bold text-night shadow-md focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout" x-on:click="$dispatch('open-photo-viewer', 0)">
                    <flux:icon.photo variant="mini" />
                    {{ __('See the :count photos', ['count' => $total]) }}
                </button>
            @endif
        </div>
    @else
        @php($side = $photos->slice(1, 2)->values())

        <div x-data {{ $attributes->class(['relative hidden h-[28rem] gap-3 lg:grid', 'grid-cols-3 grid-rows-2' => $side->isNotEmpty()]) }} data-test="gallery">
            <button type="button" @class(['group block overflow-hidden rounded-[28px] bg-sand focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout focus-visible:ring-offset-2 focus-visible:ring-offset-night', 'col-span-2 row-span-2' => $side->isNotEmpty()]) x-on:click="$dispatch('open-photo-viewer', 0)" aria-label="{{ __('Enlarge photo :number of :total', ['number' => 1, 'total' => $total]) }}">
                <img
                    src="{{ $cover->webUrl() }}"
                    @if ($cover->width > $thumbWidth)
                        srcset="{{ $cover->thumbUrl() }} {{ $thumbWidth }}w, {{ $cover->webUrl() }} {{ $cover->width }}w"
                        sizes="{{ $coverSizes }}"
                    @endif
                    width="{{ $cover->width }}"
                    height="{{ $cover->height }}"
                    alt="{{ $cover->alt !== '' ? $cover->alt : $project->name }}"
                    fetchpriority="high"
                    decoding="async"
                    class="size-full object-cover transition duration-500 ease-out group-hover:scale-[1.02] motion-reduce:transition-none motion-reduce:group-hover:scale-100"
                >
            </button>

            @foreach ($side as $photo)
                <button type="button" @class(['group block overflow-hidden rounded-[28px] bg-sand focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout focus-visible:ring-offset-2 focus-visible:ring-offset-night', 'row-span-2' => $side->count() === 1]) x-on:click="$dispatch('open-photo-viewer', {{ $loop->iteration }})" aria-label="{{ __('Enlarge photo :number of :total', ['number' => $loop->iteration + 1, 'total' => $total]) }}" wire:key="gallery-{{ $photo->id }}">
                    <img
                        src="{{ $photo->thumbUrl() }}"
                        @if ($photo->width > $thumbWidth)
                            srcset="{{ $photo->thumbUrl() }} {{ $thumbWidth }}w, {{ $photo->webUrl() }} {{ $photo->width }}w"
                            sizes="(min-width: 1152px) 360px, 33vw"
                        @endif
                        width="{{ $photo->width }}"
                        height="{{ $photo->height }}"
                        alt="{{ $photo->alt !== '' ? $photo->alt : $project->name }}"
                        loading="lazy"
                        decoding="async"
                        class="size-full object-cover transition duration-500 ease-out group-hover:scale-[1.03] motion-reduce:transition-none motion-reduce:group-hover:scale-100"
                    >
                </button>
            @endforeach

            @if ($total > 1)
                <button type="button" class="absolute right-4 bottom-4 inline-flex min-h-11 items-center gap-2 rounded-full bg-white/95 px-4 text-sm font-bold text-night shadow-md hover:bg-white focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout focus-visible:ring-offset-2 focus-visible:ring-offset-night" x-on:click="$dispatch('open-photo-viewer', 0)" data-test="gallery-all">
                    <flux:icon.photo variant="mini" />
                    {{ __('See the :count photos', ['count' => $total]) }}
                </button>
            @endif
        </div>
    @endif
@endif
