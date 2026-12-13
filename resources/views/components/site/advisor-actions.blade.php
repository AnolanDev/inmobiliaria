{{--
    An advisor's contact buttons: WhatsApp (with the given message), "Llamar"
    (tel:) and "Correo" (mailto:), each one only with its data, and each
    with the advisor's name for screen readers. Never the number or the
    address as text: spam robots harvest it (the href is still in the page,
    so this only keeps out the simple ones; the advisor authorized
    publishing these data). Stacked, for the advisors page cards:
    WhatsApp across the whole card and, under it, "Llamar" and "Correo"
    side by side with the same width (one alone takes the whole width).
--}}
@props(['advisor', 'message', 'stacked' => false])

@use('App\Support\WhatsAppLink')

@php
    $hasSecondary = $advisor->phone !== null || $advisor->email !== null;
    $bothSecondary = $advisor->phone !== null && $advisor->email !== null;
    // Stacked (the advisors page cards): WhatsApp across the card, then "Llamar" and "Correo" side by side, the same width; tighter padding so they fit four cards a row.
    $whatsappClasses = $stacked ? 'w-full text-center' : '';
    $secondaryClasses = $stacked ? 'w-full text-center' : '';
@endphp

@if ($advisor->whatsapp !== null || $hasSecondary)
    <div {{ $attributes->class($stacked ? 'grid gap-2' : 'flex flex-wrap gap-2') }} data-test="advisor-actions">
        @if ($advisor->whatsapp !== null)
            <x-site.button
                variant="whatsapp"
                :href="WhatsAppLink::to($advisor->whatsapp, $message)"
                target="_blank"
                rel="noopener noreferrer"
                aria-label="{{ __('Write to :name on WhatsApp', ['name' => $advisor->name]) }}"
                :class="$whatsappClasses"
                :padding="$stacked ? 'px-4' : 'px-6'"
                data-test="advisor-whatsapp"
            >{{ __('Write on WhatsApp') }}</x-site.button>
        @endif
        @if ($hasSecondary)
            @if ($stacked)
                <div @class(['grid gap-2', 'grid-cols-2' => $bothSecondary]) data-test="advisor-secondary-actions">
            @endif
            @if ($advisor->phone !== null)
                <x-site.button variant="secondary" :href="'tel:'.$advisor->phone" aria-label="{{ __('Call :name', ['name' => $advisor->name]) }}" :class="$secondaryClasses" :padding="$stacked ? 'px-3' : 'px-5'" data-test="advisor-call">
                    <flux:icon.phone variant="mini" class="shrink-0" />
                    {{ __('Call') }}
                </x-site.button>
            @endif
            @if ($advisor->email !== null)
                <x-site.button variant="secondary" :href="'mailto:'.$advisor->email" aria-label="{{ __('Send an email to :name', ['name' => $advisor->name]) }}" :class="$secondaryClasses" :padding="$stacked ? 'px-3' : 'px-5'" data-test="advisor-email">
                    <flux:icon.envelope variant="mini" class="shrink-0" />
                    {{ __('Mail') }}
                </x-site.button>
            @endif
            @if ($stacked)
                </div>
            @endif
        @endif
    </div>
@endif
