{{--
    "Quiero que me contacten", in the main column of the project and unit
    pages: the
    project's public advisors, in the project's order, each with a WhatsApp
    chat that already names the project (and the unit). When no advisor has
    WhatsApp, the site's general number takes the same message. Without
    advisors and without the general number, there is nothing to offer:
    no block, not even its title. Its id (asesores) lets the phone bar step
    aside while it is in view: never two WhatsApp buttons at once.
--}}
@props(['advisors', 'message'])

@php($generalLink = $advisors->contains(fn ($advisor) => $advisor->whatsapp !== null) ? null : \App\Models\SiteSetting::current()->whatsappLink($message))

@use('App\Support\ColombianPhone')
@use('App\Support\WhatsAppLink')

@if ($advisors->isNotEmpty() || $generalLink !== null)
<section id="asesores" {{ $attributes->class('scroll-mt-6') }} aria-labelledby="contact" data-test="advisor-contacts">
    <h2 id="contact" class="font-display text-3xl font-black text-night">{{ __('I want to be contacted') }}</h2>

    @if ($advisors->isNotEmpty())
        <p class="mt-3 text-muted">{{ __('Write to one of our advisors:') }}</p>

        <ul class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach ($advisors as $advisor)
                <li class="flex flex-col gap-3 border-t border-line pt-4" wire:key="advisor-{{ $advisor->id }}" data-test="advisor">
                    <div class="flex items-center gap-3">
                        @if ($advisor->photoUrl() !== null)
                            <img src="{{ $advisor->photoUrl() }}" alt="" width="48" height="48" loading="lazy" decoding="async" class="size-12 rounded-full object-cover">
                        @else
                            <span class="flex size-12 items-center justify-center rounded-full bg-sand font-display font-black text-night" aria-hidden="true">{{ mb_strtoupper(mb_substr($advisor->name, 0, 1)) }}</span>
                        @endif
                        <div class="min-w-0">
                            <p class="font-bold text-night">{{ $advisor->name }}</p>
                            @if ($advisor->phone !== null)
                                <a href="tel:{{ $advisor->phone }}" class="text-sm text-dream underline">{{ ColombianPhone::format($advisor->phone) }}</a>
                            @endif
                            @if ($advisor->email !== null)
                                <a href="mailto:{{ $advisor->email }}" class="block truncate text-sm text-dream underline">{{ $advisor->email }}</a>
                            @endif
                        </div>
                    </div>
                    @if ($advisor->whatsapp !== null)
                        <x-site.button
                            variant="whatsapp"
                            :href="WhatsAppLink::to($advisor->whatsapp, $message)"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="{{ __('Write to :name on WhatsApp', ['name' => $advisor->name]) }}"
                        >{{ __('Write on WhatsApp') }}</x-site.button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($generalLink !== null)
        <x-site.button variant="whatsapp" class="mt-4 w-full" :href="$generalLink" target="_blank" rel="noopener noreferrer" data-test="general-whatsapp">{{ __('Write to us on WhatsApp') }}</x-site.button>
    @endif
</section>
@endif
