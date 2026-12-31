{{--
    Contact buttons: WhatsApp (a ready chat link), "Llamar" (tel:) and
    "Correo" (mailto:), each one only with its data, and "Llamar" and
    "Correo" with the name of whom they reach for screen readers. Used for
    an advisor (x-site.advisor-actions) and for the company (the contact
    page and the footer). The buttons never show the number or the address:
    where they go as text (the company, on the contact page), the page
    writes them apart.

    Stacked (the advisors page cards): WhatsApp across the whole width and,
    under it, "Llamar" and "Correo" side by side with the same width (one
    alone takes the whole width), with a tighter padding. The data-test
    names carry the given prefix (advisor-whatsapp, contact-call…).
--}}
@props([
    'name',
    'whatsappHref' => null,
    'whatsappLabel' => null,
    'whatsappAriaLabel' => null,
    'phone' => null,
    'email' => null,
    'stacked' => false,
    'test' => 'contact',
])

@php
    $hasSecondary = $phone !== null || $email !== null;
    $bothSecondary = $phone !== null && $email !== null;
    $fullWidth = $stacked ? 'w-full text-center' : '';
@endphp

@if ($whatsappHref !== null || $hasSecondary)
    <div {{ $attributes->class($stacked ? 'grid gap-2' : 'flex flex-wrap gap-2') }} data-test="{{ $test }}-actions">
        @if ($whatsappHref !== null)
            <x-site.button
                variant="whatsapp"
                :href="$whatsappHref"
                target="_blank"
                rel="noopener noreferrer"
                :aria-label="$whatsappAriaLabel"
                :class="$fullWidth"
                :padding="$stacked ? 'px-4' : 'px-6'"
                data-test="{{ $test }}-whatsapp"
            >{{ $whatsappLabel ?? __('Write on WhatsApp') }}</x-site.button>
        @endif
        @if ($hasSecondary)
            @if ($stacked)
                <div @class(['grid gap-2', 'grid-cols-2' => $bothSecondary]) data-test="{{ $test }}-secondary-actions">
            @endif
            @if ($phone !== null)
                <x-site.button variant="secondary" :href="'tel:'.$phone" aria-label="{{ __('Call :name', ['name' => $name]) }}" :class="$fullWidth" :padding="$stacked ? 'px-3' : 'px-5'" data-test="{{ $test }}-call">
                    <flux:icon.phone variant="mini" class="shrink-0" />
                    {{ __('Call') }}
                </x-site.button>
            @endif
            @if ($email !== null)
                <x-site.button variant="secondary" :href="'mailto:'.$email" aria-label="{{ __('Send an email to :name', ['name' => $name]) }}" :class="$fullWidth" :padding="$stacked ? 'px-3' : 'px-5'" data-test="{{ $test }}-email">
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
