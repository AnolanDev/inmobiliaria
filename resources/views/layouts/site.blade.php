{{--
    The public site: brand colors and fonts, always light, without Flux's
    appearance switch. The trade name, the logo and the icons come from the
    site settings (neutral values while they are empty). Pages without
    advisors of their own (home and catalog) ask for the floating general
    WhatsApp button.

    The menu (Inicio, Proyectos, Asesores, Cómo comprar, Contacto; across
    from 1024 px, behind "Menú" below) marks the current page (home,
    catalog, advisors or contact) with aria-current="page" and an underline
    in the accent blue; on the project and unit pages, "Proyectos" gets the
    same underline with aria-current="true" (the current section: the page
    is the project, not the catalog). "Asesores" is there only while an
    advisor is public (Advisor::anyPublic()). "Cómo comprar" is an anchor
    and is never marked. The footer (id "contacto": the floating WhatsApp
    and the phone bar step aside while it is in view) carries the company's
    social networks that have an address, the general WhatsApp, "Llamar"
    and "Correo" with the public phone and email, the office address and
    the opening hours, each one only with its data, and ends with a
    discreet "Acceso para asesores" to the sign-in screen, which the menu
    does not carry.

    The header's "Agendar visita" exists only where its form does: with a
    published privacy policy, on the pages that have the form (visitForm:
    project, unit, contact, and home while it has published projects), to
    that form; elsewhere, to the form of the contact page, and only while
    there is a published project (without one, no page has the form).

    Meta tags: every page gets its description, canonical address (without
    query string), Open Graph and Twitter card. The image is an absolute
    URL; without one, the logo, and without logo, none. The canonical and
    og:url hang from APP_URL (App\Support\PublicUrl), not from the host of
    the request. Pages with the catalog (home and catalog) are not indexed
    while a filter is in the URL (App\Support\CatalogFilters): their
    canonical is the page without filters.
--}}
@props([
    'title' => null,
    'description' => null,
    'image' => null,
    'catalog' => false,
    'generalWhatsapp' => false,
    'visitForm' => false,
    'indexable' => true,
])

@php
    $siteSettings = \App\Models\SiteSetting::current();
    $tradeName = $siteSettings->tradeName();
    $pageTitle = filled($title) ? $title.' - '.$tradeName : $tradeName;
    $pageDescription = \Illuminate\Support\Str::limit(
        (string) preg_replace('/\s+/u', ' ', trim((string) ($description ?? $siteSettings->heroSubtitle()))),
        160,
    );
    $pageImage = $image ?? $siteSettings->logoUrl();
    $pageImage = $pageImage === null ? null : url($pageImage);
    $canonical = \App\Support\PublicUrl::of(url()->current());
    $filtered = $catalog && \App\Support\CatalogFilters::present(request()->query());
    $visitHref = match (true) {
        \App\Models\PrivacyPolicy::current() === null => null,
        $visitForm => '#agendar-visita',
        \App\Models\Project::forPublicSite()->exists() => route('site.contact').'#agendar-visita',
        default => null,
    };
    $menuLinkClasses = 'py-3 font-bold text-night no-underline hover:text-dream lg:py-0 [&[aria-current]]:underline [&[aria-current]]:decoration-dream [&[aria-current]]:decoration-2 [&[aria-current]]:underline-offset-8';
    $projectsCurrent = match (true) {
        request()->routeIs('projects.catalog') => 'page',
        request()->routeIs('site.project', 'site.unit') => 'true',
        default => null,
    };
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />

        <title>{{ $pageTitle }}</title>
        <meta name="description" content="{{ $pageDescription }}" />
        @if ($filtered || ! $indexable)
            <meta name="robots" content="noindex, follow" />
        @endif
        <link rel="canonical" href="{{ $canonical }}" />

        <meta property="og:type" content="website" />
        <meta property="og:site_name" content="{{ $tradeName }}" />
        <meta property="og:locale" content="es_CO" />
        <meta property="og:title" content="{{ $title ?? $tradeName }}" />
        <meta property="og:description" content="{{ $pageDescription }}" />
        <meta property="og:url" content="{{ $canonical }}" />
        @if ($pageImage !== null)
            <meta property="og:image" content="{{ $pageImage }}" />
        @endif
        <meta name="twitter:card" content="{{ $pageImage === null ? 'summary' : 'summary_large_image' }}" />

        @include('partials.favicons')

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="flex min-h-screen flex-col bg-white font-sans text-night antialiased [&_a]:underline-offset-4">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-full focus:bg-dream focus:px-4 focus:py-2 focus:text-white">
            {{ __('Skip to content') }}
        </a>

        <header x-data="{ menu: false }" class="relative border-b border-line bg-white">
            <x-site.container class="flex items-center gap-3 py-3 sm:gap-6">
                {{-- The logo never shrinks, is cut or is covered: below 640 px "Agendar visita" moves into the menu and "Menú" is an icon. --}}
                <a href="{{ route('home') }}" class="mr-auto shrink-0 text-night no-underline" aria-label="{{ __('Home') }}: {{ $tradeName }}" data-test="header-logo">
                    <x-site.logo />
                </a>

                <nav id="site-menu" aria-label="{{ __('Main menu') }}" x-bind:class="menu ? 'flex' : 'hidden lg:flex'" class="absolute inset-x-0 top-full z-40 hidden flex-col gap-1 border-b border-line bg-white px-4 pb-4 lg:static lg:flex lg:flex-row lg:items-center lg:gap-6 lg:border-0 lg:p-0">
                    @if ($visitHref !== null)
                        <x-site.button variant="night" :href="$visitHref" class="mt-3 mb-2 sm:hidden" data-test="menu-visit">{{ __('Schedule a visit') }}</x-site.button>
                    @endif
                    <a href="{{ route('home') }}" class="{{ $menuLinkClasses }}" @if (request()->routeIs('home')) aria-current="page" @endif>{{ __('Home') }}</a>
                    <a href="{{ route('projects.catalog') }}" class="{{ $menuLinkClasses }}" @if ($projectsCurrent !== null) aria-current="{{ $projectsCurrent }}" @endif>{{ __('Projects') }}</a>
                    @if (\App\Models\Advisor::anyPublic())
                        <a href="{{ route('site.advisors') }}" class="{{ $menuLinkClasses }}" @if (request()->routeIs('site.advisors')) aria-current="page" @endif data-test="menu-advisors">{{ __('Advisors') }}</a>
                    @endif
                    <a href="{{ route('home') }}#como-comprar" class="{{ $menuLinkClasses }}">{{ __('How to buy') }}</a>
                    <a href="{{ route('site.contact') }}" class="{{ $menuLinkClasses }}" @if (request()->routeIs('site.contact')) aria-current="page" @endif>{{ __('Contact') }}</a>
                </nav>

                @if ($visitHref !== null)
                    {{-- In a wrapper: a display class on the button itself would fight its inline-flex. --}}
                    <div class="hidden shrink-0 sm:block">
                        <x-site.button variant="night" :href="$visitHref" data-test="header-visit">{{ __('Schedule a visit') }}</x-site.button>
                    </div>
                @endif

                <button
                    type="button"
                    class="inline-flex size-11 shrink-0 items-center justify-center rounded-full border-2 border-night font-bold text-night focus-visible:ring-[3px] focus-visible:ring-dream focus-visible:ring-offset-2 focus-visible:outline-none sm:size-auto sm:min-h-12 sm:px-4 sm:text-sm lg:hidden"
                    x-on:click="menu = ! menu"
                    aria-expanded="false"
                    x-bind:aria-expanded="menu"
                    aria-controls="site-menu"
                    aria-label="{{ __('Menu') }}"
                    data-test="menu-button"
                >
                    <flux:icon.bars-3 class="size-6 sm:hidden" />
                    <span class="hidden sm:inline">{{ __('Menu') }}</span>
                </button>
            </x-site.container>
        </header>

        <main id="contenido" class="flex-1">
            {{ $slot }}
        </main>

        <footer id="contacto" class="bg-night text-white">
            <x-site.container class="grid gap-8 py-12 sm:grid-cols-2">
                <div class="grid content-start justify-items-start gap-3">
                    {{-- The logo for dark backgrounds, or the trade name in white. --}}
                    @if ($siteSettings->darkLogoUrl() !== null)
                        <img
                            src="{{ $siteSettings->darkLogoUrl() }}"
                            alt="{{ $tradeName }}"
                            width="{{ $siteSettings->dark_logo_width }}"
                            height="{{ $siteSettings->dark_logo_height }}"
                            class="h-10 w-auto max-w-48 object-contain"
                            data-test="footer-logo"
                        >
                    @else
                        <p class="font-display text-2xl font-black text-white" data-test="footer-name">{{ $tradeName }}</p>
                    @endif
                    <p class="max-w-sm text-white/80">{{ __('Lots and homes with direct financing and no interest.') }}</p>
                    {{-- The company's networks with an address (site settings): inline icons, nothing asked of the networks until a click. --}}
                    <x-site.social-links :links="$siteSettings->socialLinks()" class="mt-2" />
                </div>

                <div class="grid content-start justify-items-start gap-3">
                    <x-site.label class="text-sprout">{{ __('Contact') }}</x-site.label>
                    <p class="text-white/80">{{ __('Each project page shows its advisors: write to them on WhatsApp and they will answer your questions.') }}</p>
                    <a href="{{ route('projects.catalog') }}" class="font-bold text-white underline decoration-sprout decoration-2">{{ __('See the projects') }}</a>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <x-site.general-whatsapp />
                        {{-- The company's public phone and email: buttons only, the contact page writes them as text. --}}
                        <x-site.contact-actions :name="$tradeName" :phone="$siteSettings->public_phone" :email="$siteSettings->public_email" test="footer" />
                    </div>
                    @if ($siteSettings->office_address !== null)
                        <p class="flex gap-2 text-white/80" data-test="footer-address"><flux:icon.map-pin variant="mini" class="mt-0.5 shrink-0" /><span><span class="sr-only">{{ __('Office address') }}: </span>{{ $siteSettings->office_address }}</span></p>
                    @endif
                    @if ($siteSettings->opening_hours !== null)
                        <p class="flex gap-2 text-white/80" data-test="footer-hours"><flux:icon.clock variant="mini" class="mt-0.5 shrink-0" /><span class="whitespace-pre-line"><span class="sr-only">{{ __('Opening hours') }}: </span>{{ $siteSettings->opening_hours }}</span></p>
                    @endif
                </div>
            </x-site.container>

            <div class="border-t border-white/15">
                <x-site.container class="flex flex-col gap-2 py-6 text-sm text-white/80 sm:flex-row sm:flex-wrap sm:justify-between">
                    <p>{{ __('Reference images, subject to change.') }}</p>
                    {{-- Only once a version is published (PrivacyPolicy::current(), read once per request). --}}
                    @if (\App\Models\PrivacyPolicy::current() !== null)
                        <a href="{{ route('site.privacy-policy') }}" class="underline decoration-sprout decoration-2" data-test="privacy-policy-link">{{ __('Data processing policy') }}</a>
                    @endif
                    <p>© {{ now(config()->string('app.display_timezone'))->year }} {{ $tradeName }}</p>
                    <a href="{{ route('login') }}" rel="nofollow" class="text-xs text-white/70 underline decoration-white/40 hover:text-white" data-test="advisor-access">{{ __('Advisor access') }}</a>
                </x-site.container>
            </div>
        </footer>

        @if ($generalWhatsapp)
            {{-- Below 640 px, the phone bar ("Agendar visita" does not fit in the header); from 640 px, the floating WhatsApp. --}}
            <x-site.mobile-bar
                :phones-only="true"
                :visit-href="$visitHref"
                :number="$siteSettings->whatsapp_number"
                :message="__('Hello, I would like information about the projects.')"
                :label="__('Write on WhatsApp')"
                :hide-when="['portada', 'visite-el-terreno', 'contacto']"
            />
            <x-site.general-whatsapp :floating="true" />
        @endif

        @livewireScripts
    </body>
</html>
