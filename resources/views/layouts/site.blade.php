{{--
    The public site: brand colors and fonts, always light, without Flux's
    appearance switch. The general WhatsApp button and the privacy policy
    link arrive with the site settings (E5b).
--}}
@props([
    'title' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />

        <title>{{ filled($title) ? $title.' - '.config('app.name') : config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="flex min-h-screen flex-col bg-white font-sans text-night antialiased [&_a]:underline-offset-4">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-full focus:bg-dream focus:px-4 focus:py-2 focus:text-white">
            {{ __('Skip to content') }}
        </a>

        <header x-data="{ menu: false }" class="relative border-b border-line bg-white">
            <x-site.container class="flex items-center justify-between gap-4 py-3">
                <a href="{{ route('home') }}" class="text-night no-underline" aria-label="{{ __('Home') }}: {{ config('app.name') }}">
                    <x-site.logo />
                </a>

                <button
                    type="button"
                    class="inline-flex min-h-12 items-center gap-2 rounded-full border-2 border-dream px-4 font-bold text-dream sm:hidden"
                    x-on:click="menu = ! menu"
                    x-bind:aria-expanded="menu"
                    aria-controls="site-menu"
                >
                    {{ __('Menu') }}
                </button>

                <nav id="site-menu" aria-label="{{ __('Main menu') }}" x-bind:class="menu ? 'flex' : 'hidden sm:flex'" class="absolute inset-x-0 top-[4.5rem] z-40 hidden flex-col gap-1 border-b border-line bg-white px-4 pb-4 sm:static sm:flex sm:flex-row sm:items-center sm:gap-6 sm:border-0 sm:p-0">
                    <a href="{{ route('projects.catalog') }}" class="py-3 font-bold text-night underline decoration-line decoration-2 hover:text-dream hover:decoration-dream sm:py-0" @if (request()->routeIs('projects.catalog')) aria-current="page" @endif>{{ __('Projects') }}</a>
                    <a href="{{ route('home') }}#como-comprar" class="py-3 font-bold text-night underline decoration-line decoration-2 hover:text-dream hover:decoration-dream sm:py-0">{{ __('How to buy') }}</a>
                    <a href="#contacto" class="py-3 font-bold text-night underline decoration-line decoration-2 hover:text-dream hover:decoration-dream sm:py-0">{{ __('Contact') }}</a>
                </nav>
            </x-site.container>
        </header>

        <main id="contenido" class="flex-1">
            {{ $slot }}
        </main>

        <footer id="contacto" class="bg-night text-white">
            <x-site.container class="grid gap-8 py-12 sm:grid-cols-2">
                <div class="grid content-start gap-3">
                    <x-site.logo />
                    <p class="max-w-sm text-white/80">{{ __('Lots and homes with direct financing and no interest.') }}</p>
                </div>

                <div class="grid content-start gap-3">
                    <x-site.label class="text-sprout">{{ __('Contact') }}</x-site.label>
                    <p class="text-white/80">{{ __('Each project page shows its advisors: write to them on WhatsApp and they will answer your questions.') }}</p>
                    <a href="{{ route('projects.catalog') }}" class="font-bold text-white underline decoration-sprout decoration-2">{{ __('See the projects') }}</a>
                </div>
            </x-site.container>

            <div class="border-t border-white/15">
                <x-site.container class="flex flex-col gap-2 py-6 text-sm text-white/80 sm:flex-row sm:justify-between">
                    <p>{{ __('Reference images, subject to change.') }}</p>
                    <p>© {{ now(config()->string('app.display_timezone'))->year }} {{ config('app.name') }}</p>
                </x-site.container>
            </div>
        </footer>

        @livewireScripts
    </body>
</html>
