{{-- "El precio incluye": the project's list, with a check before each line. Only with data (the page asks). --}}
@props(['inclusions'])

<ul {{ $attributes->class('grid gap-2') }} data-test="price-inclusions">
    @foreach ($inclusions as $inclusion)
        <li class="flex items-start gap-2 text-night" wire:key="inclusion-{{ $inclusion->id }}">
            <flux:icon.check variant="mini" class="mt-0.5 shrink-0 text-leaf" />
            <span>{{ $inclusion->label }}</span>
        </li>
    @endforeach
</ul>
