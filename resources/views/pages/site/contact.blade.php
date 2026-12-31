{{--
    "Contáctenos": the company's channels and the visit form. The general
    WhatsApp, "Llamar" (public phone) and "Correo" (public email), each one
    only with its data; the phone and the email also as text (they are the
    company's, not personal data: the "never as text" rule is the
    advisors'), the office address, the opening hours (with their line
    breaks) and the social networks, each one only with its data. Then the
    visit form with the published projects to choose, on night, only with
    a published privacy policy. No phone bar and no floating WhatsApp: the
    channels are at the top. Never the internal email for notices. Without
    any channel nor form, a short notice with the way to the projects, and
    the page is not indexed (the sitemap leaves it out too).
--}}
@use('App\Support\ColombianPhone')

@php
    $hasChannels = $settings->hasPublicContact();
    $whatsappHref = $settings->whatsappLink(__('Hello, I would like information about the projects.'));
    $details = array_filter([
        'phone' => $settings->public_phone === null ? null : [__('Phone'), ColombianPhone::format($settings->public_phone)],
        'email' => $settings->public_email === null ? null : [__('E-mail'), $settings->public_email],
        'address' => $settings->office_address === null ? null : [__('Office address'), $settings->office_address],
        'hours' => $settings->opening_hours === null ? null : [__('Opening hours'), $settings->opening_hours],
    ]);
@endphp

<x-layouts::site
    :title="__('Contact us')"
    :description="__('Write to us on WhatsApp, call us or schedule a visit to our lot projects.')"
    :visit-form="$hasVisitForm"
    :indexable="$hasContent"
>
    <x-site.container class="py-6">
        <x-site.breadcrumbs :items="[[__('Home'), route('home')], [__('Contact'), null]]" />
    </x-site.container>

    <x-site.container class="grid gap-12 pb-16">
        <header class="grid gap-3">
            <x-site.label class="text-leaf">{{ __('Contact') }}</x-site.label>
            <h1 class="font-display text-[38px] leading-[1.05] font-black tracking-tight text-night lg:text-[72px]">{{ __('Contact us') }}</h1>
            @if ($hasContent)
                <p class="max-w-2xl text-lg text-muted lg:text-xl" data-test="contact-intro">{{ __('Write to us, call us or schedule a visit to any of our projects.') }}</p>
            @endif
        </header>

        @if (! $hasContent)
            <div class="grid justify-items-start gap-4" data-test="contact-empty">
                <p class="text-lg text-muted">{{ __('Soon you will find our contact details here.') }}</p>
                <x-site.button variant="secondary" :href="route('projects.catalog')">{{ __('See the projects') }}</x-site.button>
            </div>
        @else
            <div @class(['grid gap-12', 'lg:grid-cols-[minmax(0,1fr)_minmax(0,28rem)] lg:gap-16' => $hasChannels && $hasVisitForm])>
                @if ($hasChannels)
                    <div class="grid content-start gap-8" data-test="contact-channels">
                        <x-site.contact-actions
                            :name="$settings->tradeName()"
                            :whatsapp-href="$whatsappHref"
                            :phone="$settings->public_phone"
                            :email="$settings->public_email"
                            test="contact"
                        />

                        @if ($details !== [])
                            <dl class="grid gap-6 border-t border-line pt-6 sm:grid-cols-2" data-test="contact-details">
                                @foreach ($details as $key => [$label, $value])
                                    <div class="grid content-start gap-1">
                                        <dt class="text-sm font-bold text-muted">{{ $label }}</dt>
                                        <dd @class(['text-lg text-night', 'whitespace-pre-line' => $key === 'hours', 'break-words' => $key === 'email']) data-test="contact-{{ $key }}">{{ $value }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif

                        @if ($settings->socialLinks() !== [])
                            <div class="grid gap-3 border-t border-line pt-6">
                                <h2 class="text-sm font-bold text-muted">{{ __('Social networks') }}</h2>
                                <x-site.social-links :links="$settings->socialLinks()" :with-names="true" test="contact-social" />
                            </div>
                        @endif
                    </div>
                @endif

                @if ($hasVisitForm)
                    <div class="min-w-0">
                        <livewire:site.visit-request :on-night="true" />
                    </div>
                @endif
            </div>
        @endif
    </x-site.container>
</x-layouts::site>
