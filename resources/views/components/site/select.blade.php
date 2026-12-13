{{-- A labelled select: radius 12 px, 48 px tall, light green focus ring. On a night background, the label goes white (labelClass). --}}
@props([
    'label',
    'id',
    'labelClass' => 'text-sm font-bold text-night',
])

<div class="grid gap-1.5">
    <label for="{{ $id }}" class="{{ $labelClass }}">{{ $label }}</label>
    <select id="{{ $id }}" {{ $attributes->class('min-h-12 w-full rounded-xl border border-field bg-white px-3 text-night focus:border-dream focus:outline-none focus:ring-[3px] focus:ring-sprout') }}>
        {{ $slot }}
    </select>
</div>
