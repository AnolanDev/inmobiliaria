{{-- The panel's brand: the logo and trade name from the site settings, or the neutral ones. --}}
@props([
    'sidebar' => false,
])

@php($siteSettings = \App\Models\SiteSetting::current())

@if($sidebar)
    <flux:sidebar.brand :name="$siteSettings->tradeName()" {{ $attributes }}>
        @if ($siteSettings->logoUrl() !== null)
            <x-slot name="logo" class="flex h-8 items-center">
                <img src="{{ $siteSettings->logoUrl() }}" alt="" class="h-8 w-auto max-w-24 object-contain" />
            </x-slot>
        @else
            <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-accent text-accent-foreground">
                <x-app-logo-icon class="size-5" />
            </x-slot>
        @endif
    </flux:sidebar.brand>
@else
    <flux:brand :name="$siteSettings->tradeName()" {{ $attributes }}>
        @if ($siteSettings->logoUrl() !== null)
            <x-slot name="logo" class="flex h-8 items-center">
                <img src="{{ $siteSettings->logoUrl() }}" alt="" class="h-8 w-auto max-w-24 object-contain" />
            </x-slot>
        @else
            <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-accent text-accent-foreground">
                <x-app-logo-icon class="size-5" />
            </x-slot>
        @endif
    </flux:brand>
@endif
