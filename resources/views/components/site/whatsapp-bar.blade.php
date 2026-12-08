{{-- On phones, a WhatsApp button fixed at the bottom of the project and unit pages. --}}
@props(['advisor', 'message', 'label'])

@use('App\Support\WhatsAppLink')

@if ($advisor?->whatsapp !== null)
    <div class="h-20 sm:hidden" aria-hidden="true"></div>
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white p-3 sm:hidden" data-test="whatsapp-bar">
        <x-site.button
            variant="whatsapp"
            class="w-full"
            :href="WhatsAppLink::to($advisor->whatsapp, $message)"
            target="_blank"
            rel="noopener noreferrer"
        >{{ $label }}</x-site.button>
    </div>
@endif
