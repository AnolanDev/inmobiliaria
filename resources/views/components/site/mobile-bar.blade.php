{{--
    On phones and tablets, a bar fixed at the bottom of the project and unit
    pages: "Agendar visita" (to the page's form, only with a published
    privacy policy, like the form) and WhatsApp (the first advisor of the
    project with WhatsApp, or else the site's general number). Nothing
    without either.

    Never two WhatsApp buttons at once: it steps aside while any block with
    one is in view (the project's header actions, the advisors, "¿Este es
    su lote?" and the footer; ids missing from the page are skipped). It
    waits for Alpine (x-cloak) so it never paints over the header's
    WhatsApp before knowing it should step aside.
--}}
@props(['number', 'message', 'label'])

@use('App\Support\WhatsAppLink')

@php($withVisit = \App\Models\PrivacyPolicy::current() !== null)

@if ($number !== null || $withVisit)
    <div class="h-20 lg:hidden" aria-hidden="true"></div>
    <div
        class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white p-3 lg:hidden"
        x-data="hideWhenVisible('ficha-acciones', 'asesores', 'este-es-su-lote', 'contacto')"
        x-cloak
        x-show="! hidden"
        x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity duration-200 motion-reduce:transition-none"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        data-test="mobile-bar"
    >
        <div class="mx-auto flex max-w-xl gap-3">
            @if ($withVisit)
                <x-site.button variant="night" href="#agendar-visita" class="flex-1 px-4" data-test="mobile-bar-visit">{{ __('Schedule a visit') }}</x-site.button>
            @endif
            @if ($number !== null)
                <x-site.button
                    variant="whatsapp"
                    class="flex-1 px-4"
                    :href="WhatsAppLink::to($number, $message)"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-test="whatsapp-bar"
                >{{ $label }}</x-site.button>
            @endif
        </div>
    </div>
@endif
