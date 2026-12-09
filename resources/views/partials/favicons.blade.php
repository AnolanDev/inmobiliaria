{{-- The site's icons (site settings), or the neutral ones while there is neither a logo nor an icon. --}}
@php($siteSettings = \App\Models\SiteSetting::current())

@if ($siteSettings->icon_token !== null)
    <link rel="icon" href="{{ $siteSettings->iconUrl(32) }}" sizes="32x32" type="image/png">
    <link rel="icon" href="{{ $siteSettings->iconUrl(192) }}" sizes="192x192" type="image/png">
    <link rel="icon" href="{{ $siteSettings->iconUrl(512) }}" sizes="512x512" type="image/png">
    <link rel="apple-touch-icon" href="{{ $siteSettings->iconUrl(180) }}">
@else
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
@endif
