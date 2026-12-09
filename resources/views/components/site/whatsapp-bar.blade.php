{{--
    On phones, a WhatsApp button fixed at the bottom of the project and unit
    pages: the first advisor of the project with WhatsApp, or else the
    site's general number. Nothing without either. It steps aside while the
    footer, which may have a WhatsApp button, is in view.
--}}
@props(['number', 'message', 'label'])

@use('App\Support\WhatsAppLink')

@if ($number !== null)
    <div class="h-20 sm:hidden" aria-hidden="true"></div>
    <div
        class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white p-3 sm:hidden"
        x-data="hideWhenVisible('contacto')"
        x-show="! hidden"
        x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity duration-200 motion-reduce:transition-none"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        data-test="whatsapp-bar"
    >
        <x-site.button
            variant="whatsapp"
            class="w-full"
            :href="WhatsAppLink::to($number, $message)"
            target="_blank"
            rel="noopener noreferrer"
        >{{ $label }}</x-site.button>
    </div>
@endif
