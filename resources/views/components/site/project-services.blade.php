{{-- A project's services and infrastructure, each with its icon and optional detail. --}}
@props(['services'])

<ul {{ $attributes->class('grid gap-3 sm:grid-cols-2') }}>
    @foreach ($services as $service)
        <li class="flex items-center gap-3 rounded-xl border border-line px-4 py-3" wire:key="service-{{ $service->id }}">
            <flux:icon :icon="$service->service->icon()" class="shrink-0 text-leaf" />
            <span class="flex-1">
                <span class="block font-bold text-night">{{ $service->service->label() }}</span>
                @if ($service->detail !== null)
                    <span class="block text-sm text-muted">{{ $service->detail }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
