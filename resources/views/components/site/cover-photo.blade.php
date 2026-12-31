{{--
    A cover photo of the home page: the web version, with the thumbnail in
    srcset when the photo is wider than it. Only the first photo of the
    cover goes with high priority; the rest are lazy.
--}}
@props([
    'photo',
    'alt',
    'priority' => false,
])

@php($thumbWidth = config()->integer('media.photos.thumb_width'))

<img
    src="{{ $photo->webUrl() }}"
    @if ($photo->width > $thumbWidth)
        srcset="{{ $photo->thumbUrl() }} {{ $thumbWidth }}w, {{ $photo->webUrl() }} {{ $photo->width }}w"
        sizes="(min-width: 1152px) 1088px, 100vw"
    @endif
    width="{{ $photo->width }}"
    height="{{ $photo->height }}"
    alt="{{ $photo->alt !== '' ? $photo->alt : $alt }}"
    @if ($priority) fetchpriority="high" @else loading="lazy" @endif
    decoding="async"
    {{ $attributes->class('aspect-[4/5] h-auto w-full object-cover sm:aspect-[16/9] lg:aspect-[21/9]') }}
>
