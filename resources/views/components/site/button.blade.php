{{--
    Pill button, at least 48 px tall: primary (Azul Soñado), secondary (blue
    border) or whatsapp (Verde Hoja). The focus ring is Brote over a Noche
    band, so it shows on white (Brote alone is 1.8:1 there).
--}}
@props([
    'variant' => 'primary',
    'href' => null,
])

@php
    $classes = [
        'inline-flex min-h-12 items-center justify-center gap-2 rounded-full px-6 py-3 font-bold no-underline transition',
        'focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout focus-visible:ring-offset-2 focus-visible:ring-offset-night',
        match ($variant) {
            'secondary' => 'border-2 border-dream bg-white text-dream hover:bg-sand',
            'whatsapp' => 'bg-leaf text-white hover:bg-night',
            default => 'bg-dream text-white hover:bg-night',
        },
    ];
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button'])->class($classes) }}>{{ $slot }}</button>
@endif
