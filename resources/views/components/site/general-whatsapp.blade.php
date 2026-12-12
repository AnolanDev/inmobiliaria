{{--
    "Escríbanos por WhatsApp" with the general number of the site settings:
    nothing while there is none. Floating, it sits at the bottom corner of
    the pages without advisors of their own (home and catalog) and steps
    aside while the footer or the home page's "Walk the land" block
    (#visite-el-terreno), which have the same button, are in view.
--}}
@props(['floating' => false])

@php($link = \App\Models\SiteSetting::current()->whatsappLink(__('Hello, I would like information about the projects.')))

@if ($link !== null)
    @if ($floating)
        <div class="h-20" aria-hidden="true"></div>
        <div
            class="fixed right-4 bottom-4 z-30"
            x-data="hideWhenVisible('contacto', 'visite-el-terreno')"
            x-show="! hidden"
            x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-200 motion-reduce:transition-none"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            data-test="general-whatsapp-floating"
        >
            <x-site.button variant="whatsapp" :href="$link" target="_blank" rel="noopener noreferrer" class="shadow-lg">{{ __('Write to us on WhatsApp') }}</x-site.button>
        </div>
    @else
        <x-site.button variant="whatsapp" :href="$link" target="_blank" rel="noopener noreferrer" {{ $attributes }}>{{ __('Write to us on WhatsApp') }}</x-site.button>
    @endif
@endif
