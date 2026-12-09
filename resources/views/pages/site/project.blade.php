{{-- A published project: photos, description, amenities, video, units and map; sale terms and advisors aside. --}}
@php
    $message = __('Hello, I am interested in the project :project.', ['project' => $project->name]);
    // The first advisor of the project with WhatsApp, or else the site's general number.
    $whatsappNumber = $advisors->first(fn ($advisor) => $advisor->whatsapp !== null)?->whatsapp
        ?? \App\Models\SiteSetting::current()->whatsapp_number;
@endphp

<x-layouts::site :title="$project->name" :description="$project->plainDescription()" :image="$project->cover?->webUrl()">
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
            </header>

            @if (filled($project->description))
                <div class="max-w-none text-lg leading-relaxed text-night [&_a]:text-dream [&_a]:underline [&_ol]:list-decimal [&_ol]:ps-6 [&_p]:mb-4 [&_ul]:list-disc [&_ul]:ps-6" data-test="description">
                    {!! $project->descriptionHtml() !!}
                </div>
            @endif

            @if ($project->amenities->isNotEmpty())
                <section aria-labelledby="amenities" class="space-y-4">
                    <h2 id="amenities" class="font-display text-2xl font-extrabold text-night">{{ __('Amenities') }}</h2>
                    <x-site.amenity-list :amenities="$project->amenities" />
                </section>
            @endif

            @if ($project->videoLink() !== null || $project->videoUrl() !== null)
                <section aria-labelledby="video" class="space-y-4">
                    <h2 id="video" class="font-display text-2xl font-extrabold text-night">{{ __('Video') }}</h2>
                    <x-site.video :project="$project" />
                </section>
            @endif

            <livewire:site.project-units :project-id="$project->id" :project-slug="$project->slug" />

            @if ($project->hasMapLocation())
                <section aria-labelledby="location" class="space-y-4">
                    <h2 id="location" class="font-display text-2xl font-extrabold text-night">{{ __('Location') }}</h2>
                    <x-site.map :project="$project" />
                </section>
            @endif
        </div>

        <aside class="space-y-6 lg:sticky lg:top-6 lg:self-start">
            <x-site.sale-terms :project="$project" :available-units="$availableUnits" :lowest-price="$lowestPrice" />
            <x-site.advisor-contacts :advisors="$advisors" :message="$message" />
        </aside>
    </x-site.container>

    <x-site.whatsapp-bar :number="$whatsappNumber" :message="$message" :label="__('Write on WhatsApp')" />
</x-layouts::site>
