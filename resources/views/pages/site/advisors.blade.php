{{--
    "Nuestro equipo": the public advisors (only with their authorization
    recorded, Ley 1581), the featured ones first with a larger card, then
    the rest; each group in the manual order of "Orden en el sitio". No
    floating WhatsApp button: every card has its own. Without public
    advisors, a short notice with the way to the projects, and the page is
    not indexed (the menu and the sitemap leave it out too).
--}}
<x-layouts::site
    :title="__('Our team')"
    :description="__('Meet our team of advisors: write to them on WhatsApp, call them or send them an email.')"
    :indexable="$featured->isNotEmpty() || $others->isNotEmpty()"
>
    <x-site.container class="py-6">
        <x-site.breadcrumbs :items="[[__('Home'), route('home')], [__('Advisors'), null]]" />
    </x-site.container>

    <x-site.container class="grid gap-12 pb-16">
        <header class="grid gap-3">
            <x-site.label class="text-leaf">{{ __('Advisors') }}</x-site.label>
            <h1 class="font-display text-[38px] leading-[1.05] font-black tracking-tight text-night lg:text-[72px]">{{ __('Our team') }}</h1>
            @if ($featured->isNotEmpty() || $others->isNotEmpty())
                <p class="max-w-2xl text-lg text-muted lg:text-xl" data-test="advisors-intro">{{ __('Advisors who accompany you at every step of buying your lot.') }}</p>
            @endif
        </header>

        @if ($featured->isEmpty() && $others->isEmpty())
            <div class="grid justify-items-start gap-4" data-test="advisors-empty">
                <p class="text-lg text-muted">{{ __('Soon you will find our team of advisors here.') }}</p>
                <x-site.button variant="secondary" :href="route('projects.catalog')">{{ __('See the projects') }}</x-site.button>
            </div>
        @else
            @if ($featured->isNotEmpty())
                <section aria-label="{{ __('Featured advisors') }}" class="grid gap-10 sm:grid-cols-2 lg:grid-cols-3" data-test="advisors-featured">
                    @foreach ($featured as $advisor)
                        <x-site.advisor-card :advisor="$advisor" :featured="true" />
                    @endforeach
                </section>
            @endif

            @if ($others->isNotEmpty())
                <section @if ($featured->isNotEmpty()) aria-label="{{ __('More advisors') }}" @else aria-label="{{ __('Our team') }}" @endif class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-4" data-test="advisors-others">
                    @foreach ($others as $advisor)
                        <x-site.advisor-card :advisor="$advisor" />
                    @endforeach
                </section>
            @endif
        @endif
    </x-site.container>
</x-layouts::site>
