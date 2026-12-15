{{--
    The privacy policy in force (Ley 1581): the lawyer's text as loaded in
    the panel, then a fixed section written by the application about the
    third-party services that only start with a click of the visitor.
--}}
@use('App\Support\Format')

<x-layouts::site :title="__('Data processing policy')">
    <x-site.container class="py-6">
        <x-site.breadcrumbs :items="[[__('Home'), route('home')], [__('Data processing policy'), null]]" />
    </x-site.container>

    <x-site.container class="pb-14">
        <article class="max-w-3xl space-y-10">
            <header class="space-y-2">
                <h1 class="font-display text-4xl leading-tight font-black text-night">{{ __('Data processing policy') }}</h1>
                <p class="text-muted" data-test="policy-version">
                    {{ __('Version :version, published on :date', ['version' => $policy->version, 'date' => Format::date($policy->published_at)]) }}
                </p>
            </header>

            <div class="leading-relaxed text-night [&_a]:text-dream [&_a]:underline [&_h1]:mt-8 [&_h1]:mb-3 [&_h1]:font-display [&_h1]:text-2xl [&_h1]:font-black [&_h2]:mt-6 [&_h2]:mb-2 [&_h2]:font-display [&_h2]:text-xl [&_h2]:font-bold [&_h3]:mt-4 [&_h3]:mb-2 [&_h3]:font-bold [&_ol]:mb-4 [&_ol]:list-decimal [&_ol]:ps-6 [&_p]:mb-4 [&_ul]:mb-4 [&_ul]:list-disc [&_ul]:ps-6" data-test="policy-body">
                {!! $policy->bodyHtml() !!}
            </div>

            <section class="space-y-4 rounded-2xl border border-line bg-sand p-6" data-test="third-party-services">
                <h2 class="font-display text-2xl font-black text-night">{{ __('Third-party services that start with a click') }}</h2>
                <p class="text-night">{{ __('This website does not contact any third party while you browse it. The following services only start when you press their button, and from then on the provider receives your IP address:') }}</p>
                <ul class="list-disc space-y-2 ps-6 text-night">
                    <li>{{ __('Maps: when you press ":button", the map is loaded from OpenStreetMap; ":link" opens the OpenStreetMap website.', ['button' => __('Show map'), 'link' => __('Open in the map')]) }}</li>
                    <li>{{ __('Videos: when you press ":button" on a YouTube or Vimeo video, the video loads from that provider, which may also set its own cookies. Videos hosted on this website contact no third party.', ['button' => __('Play video')]) }}</li>
                    <li>{{ __('WhatsApp: when you press a WhatsApp button, WhatsApp opens with a prefilled message, and you decide whether to send it.') }}</li>
                </ul>
                <p class="text-night">{{ __('The fonts are hosted on this website, and there is no analytics or advertising tracking. The website only uses the technical cookies it needs to work (session and form protection).') }}</p>
            </section>
        </article>
    </x-site.container>
</x-layouts::site>
