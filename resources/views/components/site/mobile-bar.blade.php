{{--
    A bar fixed at the bottom of the screen: "Agendar visita" (to a visit
    form, only with a published privacy policy, like the form) and WhatsApp.
    Nothing without either.

    - Project and unit pages (the defaults), on phones and tablets (below
      1024 px): the form of the page, and the first advisor of the project
      with WhatsApp, or else the site's general number.
    - Home page and catalog, on phones only (below 640 px, where "Agendar
      visita" does not fit in the header; from 640 px the floating
      WhatsApp takes over): the form of "Camine el terreno" on the home
      page (from the catalog, the one of the home page) and the general
      number.

    Never two WhatsApp buttons at once: it steps aside while any block with
    one is in view (by default the project's header actions, the advisors,
    "¿Este es su lote?" and the footer; ids missing from the page are
    skipped). It waits for Alpine (x-cloak) so it never paints over those
    blocks before knowing it should step aside. No space is kept for it
    after the footer: the footer is always among those blocks, so the bar
    never covers the end of the page.
--}}
@props([
    'number',
    'message',
    'label',
    'visitHref' => '#agendar-visita',
    'hideWhen' => ['ficha-acciones', 'asesores', 'este-es-su-lote', 'contacto'],
    'phonesOnly' => false,
])

@use('App\Support\WhatsAppLink')

@php
    $withVisit = $visitHref !== null && \App\Models\PrivacyPolicy::current() !== null;
    // Written whole, so Tailwind finds both.
    $hiddenFrom = $phonesOnly ? 'sm:hidden' : 'lg:hidden';
    $watched = collect($hideWhen)->map(fn (string $id): string => "'".$id."'")->implode(', ');
@endphp

@if ($number !== null || $withVisit)
    <div
        class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white p-3 {{ $hiddenFrom }}"
        x-data="hideWhenVisible({{ $watched }})"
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
                <x-site.button variant="night" :href="$visitHref" class="flex-1" padding="px-4" data-test="mobile-bar-visit">{{ __('Schedule a visit') }}</x-site.button>
            @endif
            @if ($number !== null)
                <x-site.button
                    variant="whatsapp"
                    class="flex-1"
                    padding="px-4"
                    :href="WhatsAppLink::to($number, $message)"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-test="whatsapp-bar"
                >{{ $label }}</x-site.button>
            @endif
        </div>
    </div>
@endif
