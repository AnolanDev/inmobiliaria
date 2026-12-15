{{--
    Breadcrumbs: a list of [label, url]; the last one is the current page
    (url null), marked with aria-current and without a link. The "›"
    separators are hidden from screen readers.

    With the same items, in the same order, the BreadcrumbList structured
    data (JSON-LD) for search engines. Its addresses hang from APP_URL
    (App\Support\PublicUrl, like the canonical), never from the host of the
    request; the current page's is its canonical address. JSON_HEX_TAG
    turns < and > into < and >, so no name can close the script.
--}}
@props(['items'])

@php
    $structuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => collect($items)->values()->map(fn (array $item, int $index): array => [
            '@type' => 'ListItem',
            'position' => $index + 1,
            'name' => $item[0],
            'item' => \App\Support\PublicUrl::of($item[1] ?? url()->current()),
        ])->all(),
    ];
@endphp

<nav aria-label="{{ __('Breadcrumbs') }}" {{ $attributes->class('text-sm text-muted') }} data-test="breadcrumbs">
    <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        @foreach ($items as [$label, $url])
            <li class="flex min-w-0 items-center gap-2">
                @if (! $loop->first)
                    <span aria-hidden="true" class="text-field">›</span>
                @endif
                @if ($url !== null)
                    <a href="{{ $url }}" class="text-muted no-underline hover:text-dream hover:underline">{{ $label }}</a>
                @else
                    <span aria-current="page" class="truncate font-bold text-night">{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>

<script type="application/ld+json">{!! json_encode($structuredData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>
