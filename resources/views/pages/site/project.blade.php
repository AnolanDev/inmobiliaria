{{--
    A published project after design v2. Each block only appears with data,
    and without data its title does not appear either.

    - On phones and tablets: the cover across the whole width and the
      content in a rounded sheet that rises over it; on desktop: the
      breadcrumbs, the header and the mosaic of photos.
    - Header: the big name, "Agendar visita" (only with a published privacy
      policy, to the form of this page), WhatsApp (the first public
      advisor with WhatsApp, or else the general number) and the brochure
      download.
    - The facts strip, then the amenities with their status (what draws
      buyers the most), the summary with the full description folded, the
      video, services, the site plan, the units as cards, the sale terms,
      the advisors, legal certainty and "Cómo llegar" (travel times and the
      map, after a click).
    - Aside: only the visit form on night (with a published policy); on
      desktop it stays in place while scrolling only if it fits the window.
      Without it, the main column takes the whole width.
    - The phone bar ("Agendar visita" and WhatsApp) steps aside while a
      block with WhatsApp is in view: never two at once.
--}}
@use('App\Support\WhatsAppLink')

@php
    $message = __('Hello, I am interested in the project :project.', ['project' => $project->name]);
    // The first advisor of the project with WhatsApp, or else the site's general number.
    $whatsappNumber = $advisors->first(fn ($advisor) => $advisor->whatsapp !== null)?->whatsapp
        ?? \App\Models\SiteSetting::current()->whatsapp_number;
    $hasVisitForm = \App\Models\PrivacyPolicy::current() !== null;
    $hasActions = $hasVisitForm || $whatsappNumber !== null || $project->hasBrochure();
    $hasPhotos = $project->photos->isNotEmpty();
    $place = $project->municipality === null ? null : $project->municipality->name.', '.$project->municipality->department->name;
    $hasLegal = $project->deedLabel() !== null || $project->subdivision_license_number !== null || $project->subdivision_license_date !== null || $project->priceInclusions->isNotEmpty();
    $sectionTitle = 'font-display text-3xl font-black text-night';
@endphp

<x-layouts::site :title="$project->name" :description="$project->summary ?? $project->plainDescription()" :image="$project->cover?->webUrl()" :visit-form="true">
    <x-site.gallery :project="$project" layout="hero" />

    <div @class(['relative bg-white', '-mt-8 rounded-t-[28px] lg:mt-0 lg:rounded-none' => $hasPhotos]) data-test="project-sheet">
        <x-site.container class="grid gap-8 pt-6 lg:gap-10 lg:pt-8">
            <x-site.breadcrumbs :items="[[__('Home'), route('home')], [__('Projects'), route('projects.catalog')], [$project->name, null]]" />

            <header class="grid gap-6">
                <div class="grid gap-3">
                    @if ($project->zone !== null)
                        <x-site.label class="text-leaf">{{ $project->zone->label() }}</x-site.label>
                    @endif
                    <h1 class="font-display text-[38px] leading-[1.05] font-black tracking-tight text-night lg:text-[72px]">{{ $project->name }}</h1>
                    @if ($place !== null)
                        <p class="text-lg text-muted">{{ $place }}</p>
                    @endif
                </div>

                @if ($hasActions)
                    <div id="ficha-acciones" class="flex flex-wrap gap-3" data-test="project-actions">
                        @if ($hasVisitForm)
                            <x-site.button href="#agendar-visita" data-test="project-visit">
                                <flux:icon.calendar-days variant="mini" />
                                {{ __('Schedule a visit') }}
                            </x-site.button>
                        @endif
                        @if ($whatsappNumber !== null)
                            <x-site.button variant="whatsapp" :href="WhatsAppLink::to($whatsappNumber, $message)" target="_blank" rel="noopener noreferrer" data-test="project-whatsapp">{{ __('Write on WhatsApp') }}</x-site.button>
                        @endif
                        @if ($project->hasBrochure())
                            <x-site.button variant="secondary" :href="route('site.brochure', $project->slug)" download data-test="brochure-download">
                                <flux:icon.arrow-down-tray variant="mini" />
                                {{ __('Download brochure') }}
                            </x-site.button>
                        @endif
                    </div>
                @endif
            </header>

            <x-site.gallery :project="$project" />

            <x-site.project-facts :project="$project" :lot-sizes="$lotSizes" :available-units="$availableUnits" :lowest-price="$lowestPrice" />
        </x-site.container>

        <x-site.container @class(['grid gap-14 pt-12 pb-16 lg:gap-16', 'lg:grid-cols-[minmax(0,1fr)_22rem]' => $hasVisitForm]) data-test="project-columns">
            <div class="grid min-w-0 content-start gap-14">
                @if ($project->amenities->isNotEmpty())
                    <section aria-labelledby="amenities" class="grid gap-6" data-test="amenities">
                        <h2 id="amenities" class="{{ $sectionTitle }}">{{ __('Amenities') }}</h2>
                        <x-site.amenity-list :amenities="$project->amenities" />
                    </section>
                @endif

                @if ($project->summary !== null || filled($project->description))
                    <section aria-labelledby="about" class="grid gap-4">
                        <h2 id="about" class="{{ $sectionTitle }}">{{ __('About the project') }}</h2>
                        @if ($project->summary !== null)
                            <p class="text-xl leading-relaxed text-night" data-test="summary">{{ $project->summary }}</p>
                        @endif
                        @if (filled($project->description))
                            @php($descriptionClasses = 'max-w-none text-lg leading-relaxed text-night [&_a]:text-dream [&_a]:underline [&_ol]:list-decimal [&_ol]:ps-6 [&_p]:mb-4 [&_ul]:list-disc [&_ul]:ps-6')
                            {{-- With a summary, the full description is folded; without one, it is the text. --}}
                            @if ($project->summary !== null)
                                <details class="group border-y border-line" data-test="description-details">
                                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 py-4 font-bold text-dream [&::-webkit-details-marker]:hidden">
                                        {{ __('Read the full description') }}
                                        <span class="transition-transform group-open:rotate-180 motion-reduce:transition-none" aria-hidden="true">▾</span>
                                    </summary>
                                    <div class="{{ $descriptionClasses }} pb-4" data-test="description">
                                        {!! $project->descriptionHtml() !!}
                                    </div>
                                </details>
                            @else
                                <div class="{{ $descriptionClasses }}" data-test="description">
                                    {!! $project->descriptionHtml() !!}
                                </div>
                            @endif
                        @endif
                    </section>
                @endif

                @if ($project->videoLink() !== null || $project->videoUrl() !== null)
                    <section aria-labelledby="video" class="grid gap-6">
                        <h2 id="video" class="{{ $sectionTitle }}">{{ __('Video') }}</h2>
                        <x-site.video :project="$project" />
                    </section>
                @endif

                @if ($project->services->isNotEmpty())
                    <section aria-labelledby="services" class="grid gap-6" data-test="services">
                        <h2 id="services" class="{{ $sectionTitle }}">{{ __('Services and infrastructure') }}</h2>
                        <x-site.project-services :services="$project->services" />
                    </section>
                @endif

                @if ($project->masterplan_path !== null)
                    <section aria-labelledby="masterplan" class="grid gap-6" data-test="masterplan">
                        <h2 id="masterplan" class="{{ $sectionTitle }}">{{ __('Site plan') }}</h2>
                        <x-site.masterplan :project="$project" />
                    </section>
                @endif

                <livewire:site.project-units :project-id="$project->id" :project-slug="$project->slug" />

                <x-site.sale-terms :project="$project" :available-units="$availableUnits" :lowest-price="$lowestPrice" />

                <x-site.advisor-contacts :advisors="$advisors" :message="$message" />

                @if ($hasLegal)
                    <section aria-labelledby="legal" class="grid gap-6" data-test="legal-details">
                        <h2 id="legal" class="{{ $sectionTitle }}">{{ __('Legal certainty') }}</h2>
                        <x-site.legal-details :project="$project" />
                    </section>
                @endif

                @if ($project->travelTimes->isNotEmpty() || $project->hasMapLocation())
                    <section aria-labelledby="how-to-get-there" class="grid gap-6" data-test="how-to-get-there">
                        <h2 id="how-to-get-there" class="{{ $sectionTitle }}">{{ __('How to get there') }}</h2>
                        @if ($project->travelTimes->isNotEmpty())
                            <div class="grid gap-3" data-test="travel-times">
                                <h3 class="font-display text-lg font-extrabold text-night">{{ __('Travel times') }}</h3>
                                <x-site.travel-times :travel-times="$project->travelTimes" />
                            </div>
                        @endif
                        @if ($project->hasMapLocation())
                            <x-site.map :project="$project" />
                        @endif
                    </section>
                @endif
            </div>

            @if ($hasVisitForm)
                <aside x-data="stickyIfFits" x-bind:class="fits ? 'lg:sticky lg:top-6' : ''" class="lg:self-start" data-test="project-aside">
                    <livewire:site.visit-request :project-id="$project->id" :on-night="true" />
                </aside>
            @endif
        </x-site.container>
    </div>

    <x-site.photo-viewer :project="$project" />

    <x-site.mobile-bar :number="$whatsappNumber" :message="$message" :label="__('Write on WhatsApp')" />
</x-layouts::site>
