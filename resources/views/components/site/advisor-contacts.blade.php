{{--
    "Quiero que me contacten": the place of E6's contact form. Until then it
    shows the project's public advisors, in the project's order, each with
    a WhatsApp chat that already names the project (and the unit). When no
    advisor has WhatsApp, the site's general number takes the same message.
--}}
@props(['advisors', 'message'])

@php($generalLink = $advisors->contains(fn ($advisor) => $advisor->whatsapp !== null) ? null : \App\Models\SiteSetting::current()->whatsappLink($message))

@use('App\Support\ColombianPhone')
@use('App\Support\WhatsAppLink')

<section {{ $attributes->class('rounded-[20px] border border-line bg-white p-6') }} aria-labelledby="contact" data-test="advisor-contacts">
    <h2 id="contact" class="font-display text-2xl font-extrabold text-night">{{ __('I want to be contacted') }}</h2>

    @if ($advisors->isEmpty())
        <p class="mt-3 text-muted">{{ __('Soon you will find here how to reach our advisors.') }}</p>
    @else
        <p class="mt-3 text-muted">{{ __('Write to one of our advisors:') }}</p>

        <ul class="mt-4 grid gap-4">
            @foreach ($advisors as $advisor)
                <li class="flex flex-col gap-3 rounded-xl border border-line p-4" wire:key="advisor-{{ $advisor->id }}" data-test="advisor">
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
