{{--
    The site's logo for light backgrounds (site settings), or a neutral logo
    with the trade name (or the app name) while none is loaded. The footer,
    which is dark, has its own (layouts/site).
--}}
@php($siteSettings = \App\Models\SiteSetting::current())

@if ($siteSettings->logoUrl() !== null)
    <img
        src="{{ $siteSettings->logoUrl() }}"
        alt="{{ $siteSettings->tradeName() }}"
        width="{{ $siteSettings->logo_width }}"
        height="{{ $siteSettings->logo_height }}"
        {{ $attributes->class('h-10 w-auto max-w-48 object-contain') }}
        data-test="site-logo"
    >
@else
    <span {{ $attributes->class('inline-flex items-center gap-2') }}>
        <span class="flex size-10 items-center justify-center rounded-xl bg-dream text-white">
            <x-app-logo-icon class="size-6" />
        </span>
        <span class="max-w-40 font-display text-lg leading-tight font-black">{{ $siteSettings->tradeName() }}</span>
    </span>
@endif
