{{--
    An advisor's contact buttons (x-site.contact-actions): WhatsApp (with
    the given message), "Llamar" (tel:) and "Correo" (mailto:), each one
    only with its data, and each with the advisor's name for screen
    readers. Never the number or the address as text: spam robots harvest
    it (the href is still in the page, so this only keeps out the simple
    ones; the advisor authorized publishing these data). Stacked, for the
    advisors page cards: WhatsApp across the whole card and, under it,
    "Llamar" and "Correo" side by side with the same width (one alone takes
    the whole width).
--}}
@props(['advisor', 'message', 'stacked' => false])

@use('App\Support\WhatsAppLink')

<x-site.contact-actions
    {{ $attributes }}
    :name="$advisor->name"
    :whatsapp-href="$advisor->whatsapp === null ? null : WhatsAppLink::to($advisor->whatsapp, $message)"
    :whatsapp-aria-label="__('Write to :name on WhatsApp', ['name' => $advisor->name])"
    :phone="$advisor->phone"
    :email="$advisor->email"
    :stacked="$stacked"
    test="advisor"
/>
