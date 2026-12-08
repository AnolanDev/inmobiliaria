<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-2">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium" wire:navigate>
                    @php($siteSettings = \App\Models\SiteSetting::current())
                    @if ($siteSettings->logoUrl() !== null)
                        <img src="{{ $siteSettings->logoUrl() }}" alt="" width="{{ $siteSettings->logo_width }}" height="{{ $siteSettings->logo_height }}" class="mb-1 h-12 w-auto max-w-56 object-contain" />
                    @else
                        <span class="flex h-9 w-9 mb-1 items-center justify-center rounded-md">
                            <x-app-logo-icon class="size-9 text-accent-content" />
                        </span>
                    @endif
                    <span class="text-lg font-semibold" data-test="trade-name">{{ $siteSettings->tradeName() }}</span>
                </a>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
