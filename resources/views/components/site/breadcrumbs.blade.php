{{-- Breadcrumbs: a list of [label, url]; the last one is the current page (url null). --}}
@props(['items'])

<nav aria-label="{{ __('Breadcrumbs') }}" {{ $attributes->class('text-sm text-muted') }}>
    <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        @foreach ($items as [$label, $url])
            <li class="flex items-center gap-2">
                @if (! $loop->first)
                    <span aria-hidden="true">/</span>
                @endif
                @if ($url !== null)
                    <a href="{{ $url }}" class="text-dream underline">{{ $label }}</a>
                @else
                    <span aria-current="page" class="font-bold text-night">{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
