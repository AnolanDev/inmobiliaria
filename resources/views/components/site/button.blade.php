{{--
    Pill button, at least 48 px tall: primary (primary blue), secondary (blue
    border), night (the header's "Agendar visita"), light (white with blue
    text, the primary action on a night background, where the primary blue
    is 1.5:1) or whatsapp (dark green). The focus ring is light green over a
    night band, so it shows on white (light green alone is 1.8:1 there).
--}}
@props([
    'variant' => 'primary',
    'href' => null,
    // The side padding: a class added from outside cannot override it (both would apply, and the stylesheet's order decides).
    'padding' => 'px-6',
])

@php
    $classes = [
        'inline-flex min-h-12 items-center justify-center gap-2 rounded-full py-3 font-bold no-underline transition',
        $padding,
        'focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout focus-visible:ring-offset-2 focus-visible:ring-offset-night',
        match ($variant) {
            'secondary' => 'border-2 border-dream bg-white text-dream hover:bg-sand',
            'whatsapp' => 'bg-leaf text-white hover:bg-night',
            'night' => 'bg-night text-white hover:bg-dream',
            'light' => 'bg-white text-dream hover:bg-sand',
            default => 'bg-dream text-white hover:bg-night',
        },
    ];
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button'])->class($classes) }}>{{ $slot }}</button>
@endif
