{{--
    Where the project is. Nothing is asked of the map server until the
    visitor clicks "Ver mapa"; "Abrir en el mapa" is a plain external link.
--}}
@props(['project'])

@php
    $center = [(float) $project->latitude, (float) $project->longitude];
    $zoom = config()->integer('media.map.municipality_zoom') + 2;
    $externalUrl = 'https://www.openstreetmap.org/?mlat='.$center[0].'&mlon='.$center[1].'#map=16/'.$center[0].'/'.$center[1];
@endphp

<div x-data="{ open: false }" {{ $attributes->class('space-y-3') }} data-test="map">
    <div x-show="! open" class="flex flex-wrap items-center gap-3">
        <x-site.button variant="secondary" x-on:click="open = true">{{ __('Show map') }}</x-site.button>
        <a href="{{ $externalUrl }}" target="_blank" rel="noopener noreferrer" class="font-bold text-dream underline">{{ __('Open in the map') }}</a>
    </div>

    <template x-if="open">
        <div
            x-data="siteMap({
                tileUrl: @js(config('media.map.tile_url')),
                attribution: @js(config('media.map.attribution')),
                maxZoom: {{ config()->integer('media.map.max_zoom') }},
                center: @js($center),
                zoom: {{ $zoom }},
            })"
            class="relative z-0 h-80 w-full overflow-hidden rounded-[20px] border border-line"
            role="region"
            aria-label="{{ __('Map of :name', ['name' => $project->name]) }}"
        ></div>
    </template>
</div>
