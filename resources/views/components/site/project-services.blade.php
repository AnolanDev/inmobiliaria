{{-- A project's services and infrastructure, each with its icon and optional detail, between thin lines. --}}
@props(['services'])

<ul {{ $attributes->class('grid gap-x-8 sm:grid-cols-2') }}>
    @foreach ($services as $service)
        <li class="flex items-start gap-3 border-t border-line py-4" wire:key="service-{{ $service->id }}">
            <flux:icon :icon="$service->service->icon()" class="mt-0.5 size-6 shrink-0 text-leaf" />
            <span class="grid gap-0.5">
                <span class="font-bold text-night">{{ $service->service->label() }}</span>
                @if ($service->detail !== null)
                    <span class="text-muted">{{ $service->detail }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
