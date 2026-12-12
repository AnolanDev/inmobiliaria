{{--
    A published project: photos, summary, description, services, amenities,
    legal details, video, masterplan, units, travel times and map; sale
    terms, brochure and advisors aside. Each block only appears with data.
--}}
@php
    $message = __('Hello, I am interested in the project :project.', ['project' => $project->name]);
    // The first advisor of the project with WhatsApp, or else the site's general number.
    $whatsappNumber = $advisors->first(fn ($advisor) => $advisor->whatsapp !== null)?->whatsapp
        ?? \App\Models\SiteSetting::current()->whatsapp_number;
@endphp

<x-layouts::site :title="$project->name" :description="$project->summary ?? $project->plainDescription()" :image="$project->cover?->webUrl()" :visit-form="true">
    <x-site.container class="py-6">
        <x-site.breadcrumbs :items="[[__('Home'), route('home')], [__('Projects'), route('projects.catalog')], [$project->name, null]]" />
    </x-site.container>

    <x-site.container class="grid gap-10 pb-14 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-10">
            <x-site.gallery :project="$project" />

            <header class="space-y-2">
                @if ($project->zone !== null)
                    <x-site.label class="text-leaf">{{ $project->zone->label() }}</x-site.label>
                @endif
                <h1 class="font-display text-4xl leading-tight font-black text-night">{{ $project->name }}</h1>
                @if ($project->municipality !== null)
                    <p class="text-lg text-muted">{{ $project->municipality->name }}, {{ $project->municipality->department->name }}</p>
                @endif
                @if ($lotSizes !== '')
                    <p class="font-bold text-leaf" data-test="lot-sizes">{{ $lotSizes }}</p>
                @endif
                @if ($project->summary !== null)
                    <p class="pt-2 text-xl leading-relaxed text-night" data-test="summary">{{ $project->summary }}</p>
                @endif
            </header>

            @if (filled($project->description))
                <div class="max-w-none text-lg leading-relaxed text-night [&_a]:text-dream [&_a]:underline [&_ol]:list-decimal [&_ol]:ps-6 [&_p]:mb-4 [&_ul]:list-disc [&_ul]:ps-6" data-test="description">
                    {!! $project->descriptionHtml() !!}
                </div>
            @endif

            @if ($project->services->isNotEmpty())
                <section aria-labelledby="services" class="space-y-4" data-test="services">
                    <h2 id="services" class="font-display text-2xl font-extrabold text-night">{{ __('Services') }}</h2>
                    <x-site.project-services :services="$project->services" />
                </section>
            @endif

            @if ($project->amenities->isNotEmpty())
                <section aria-labelledby="amenities" class="space-y-4">
                    <h2 id="amenities" class="font-display text-2xl font-extrabold text-night">{{ __('Amenities') }}</h2>
                    <x-site.amenity-list :amenities="$project->amenities" />
                </section>
            @endif

            @if ($project->deedLabel() !== null || $project->subdivision_license_number !== null || $project->subdivision_license_date !== null || $project->priceInclusions->isNotEmpty())
                <section aria-labelledby="legal" class="space-y-4" data-test="legal-details">
                    <h2 id="legal" class="font-display text-2xl font-extrabold text-night">{{ __('Legal certainty') }}</h2>
                    <x-site.legal-details :project="$project" />
                </section>
            @endif

            @if ($project->videoLink() !== null || $project->videoUrl() !== null)
                <section aria-labelledby="video" class="space-y-4">
                    <h2 id="video" class="font-display text-2xl font-extrabold text-night">{{ __('Video') }}</h2>
                    <x-site.video :project="$project" />
                </section>
            @endif

            @if ($project->masterplan_path !== null)
                <section aria-labelledby="masterplan" class="space-y-4" data-test="masterplan">
                    <h2 id="masterplan" class="font-display text-2xl font-extrabold text-night">{{ __('Site plan') }}</h2>
                    <x-site.masterplan :project="$project" />
                </section>
            @endif

            <livewire:site.project-units :project-id="$project->id" :project-slug="$project->slug" />

            @if ($project->travelTimes->isNotEmpty())
                <section aria-labelledby="travel-times" class="space-y-4" data-test="travel-times">
                    <h2 id="travel-times" class="font-display text-2xl font-extrabold text-night">{{ __('Travel times') }}</h2>
                    <x-site.travel-times :travel-times="$project->travelTimes" />
                </section>
            @endif

            @if ($project->hasMapLocation())
                <section aria-labelledby="location" class="space-y-4">
                    <h2 id="location" class="font-display text-2xl font-extrabold text-night">{{ __('Location') }}</h2>
                    <x-site.map :project="$project" />
                </section>
            @endif
        </div>

        <aside class="space-y-6 lg:sticky lg:top-6 lg:self-start">
            <x-site.sale-terms :project="$project" :available-units="$availableUnits" :lowest-price="$lowestPrice" />
            @if ($project->hasBrochure())
                <x-site.button variant="secondary" :href="route('site.brochure', $project->slug)" class="w-full" download data-test="brochure-download">
                    <flux:icon.arrow-down-tray variant="mini" />
                    {{ __('Download brochure') }}
                </x-site.button>
            @endif
            <livewire:site.visit-request :project-id="$project->id" />
            <x-site.advisor-contacts :advisors="$advisors" :message="$message" />
        </aside>
    </x-site.container>

    <x-site.whatsapp-bar :number="$whatsappNumber" :message="$message" :label="__('Write on WhatsApp')" />
</x-layouts::site>
