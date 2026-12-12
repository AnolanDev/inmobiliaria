{{--
    The home page after design v2: the big title (from the site settings)
    with the subtitle beside it; the cover of the featured project with the
    search floating over its bottom edge; the trust figures; the last
    published projects; "Buy your lot in three steps"; and "Walk the land
    before you decide", with the visit form (project selector mode) and the
    general WhatsApp. Without published projects: the title, no cover and
    no search.

    The search is a plain GET form to the catalog with its own URL keys:
    the place select fills "departamento" (and "municipio") through hidden
    fields; size and budget come from config/catalog.php. Empty fields are
    left out of the URL.
--}}
@use('App\Support\BudgetRange')
@use('App\Support\LotSizeRange')

@php
    $siteSettings = \App\Models\SiteSetting::current();
    [$beforeHighlight, $highlight, $afterHighlight] = $siteSettings->heroTitleParts();
    $cover = $coverProject?->cover;
    $hasVisitForm = \App\Models\PrivacyPolicy::current() !== null && $projects->isNotEmpty();
    $showVisitBlock = $hasVisitForm || $siteSettings->whatsapp_number !== null;
@endphp

<x-layouts::site :catalog="true" :general-whatsapp="true" :visit-form="$hasVisitForm">
    <section aria-labelledby="hero-title">
        <x-site.container class="pt-10 sm:pt-16">
            <div class="grid gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] lg:items-end lg:gap-12">
                <h1 id="hero-title" class="font-display text-[38px] leading-[1.05] font-black tracking-tight text-night lg:text-[72px] xl:text-[84px]" data-test="hero-title">{{ $beforeHighlight }}<span class="text-dream">{{ $highlight }}</span>{{ $afterHighlight }}</h1>
                <p class="max-w-md text-lg text-muted lg:pb-4">{{ $siteSettings->heroSubtitle() }}</p>
            </div>
        </x-site.container>
    </section>

    @if ($coverProject !== null)
        <section aria-label="{{ __('Featured project') }}" data-test="home-cover">
            <x-site.container class="pt-8 sm:pt-12">
                <div class="relative overflow-hidden rounded-[28px] bg-sand">
                    @if ($cover !== null)
                        <img
                            src="{{ $cover->webUrl() }}"
                            @if ($cover->width > config()->integer('media.photos.thumb_width'))
                                srcset="{{ $cover->thumbUrl() }} {{ config()->integer('media.photos.thumb_width') }}w, {{ $cover->webUrl() }} {{ $cover->width }}w"
                                sizes="(min-width: 1152px) 1088px, 100vw"
                            @endif
                            width="{{ $cover->width }}"
                            height="{{ $cover->height }}"
                            alt="{{ $cover->alt !== '' ? $cover->alt : $coverProject->name }}"
                            fetchpriority="high"
                            decoding="async"
                            class="aspect-[4/5] h-auto w-full object-cover sm:aspect-[16/9] lg:aspect-[21/9]"
                        >
                    @else
                        <div class="aspect-[4/5] w-full sm:aspect-[16/9] lg:aspect-[21/9]"></div>
                    @endif

                    <a href="{{ route('site.project', $coverProject->slug) }}" class="absolute top-4 left-4 max-w-[calc(100%-2rem)] rounded-full bg-white/95 px-4 py-2 text-sm font-bold text-night no-underline shadow-sm hover:text-dream sm:top-6 sm:left-6" data-test="home-cover-project">
                        {{ $coverProject->name }}@if ($coverProject->municipality !== null)<span class="font-normal text-muted"> · {{ $coverProject->municipality->name }}</span>@endif
                    </a>
                </div>

                <form
                    method="GET"
                    action="{{ route('projects.catalog') }}"
                    role="search"
                    aria-label="{{ __('Search projects') }}"
                    x-data="{ place: '' }"
                    x-on:submit="for (const field of $el.elements) { if (field.name && field.value === '') field.disabled = true }"
                    x-on:pageshow.window="for (const field of $el.elements) { if (field.tagName === 'SELECT') field.disabled = false }"
                    class="relative z-10 mx-3 -mt-16 grid gap-1 rounded-[28px] bg-white p-3 shadow-xl sm:mx-8 sm:-mt-12 md:grid-cols-[repeat(3,minmax(0,1fr))_auto] md:items-center md:rounded-full md:p-2 md:pl-4"
                    data-test="home-search"
                >
                    <div class="grid gap-0.5 px-3 py-2">
                        <label for="search-place" class="font-label text-xs font-semibold tracking-[0.18em] text-muted uppercase">{{ __('Location') }}</label>
                        <select id="search-place" x-model="place" class="min-h-10 w-full rounded-lg border-0 bg-transparent p-0 font-bold text-night focus:ring-[3px] focus:ring-dream focus:ring-offset-2 focus:outline-none">
                            <option value="">{{ __('Anywhere') }}</option>
                            @foreach ($locations as $department)
                                <optgroup label="{{ $department['name'] }}">
                                    <option value="{{ $department['id'] }}">{{ __('All of :department', ['department' => $department['name']]) }}</option>
                                    @foreach ($department['municipalities'] as $municipality)
                                        <option value="{{ $department['id'] }}-{{ $municipality['id'] }}">{{ $municipality['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        {{-- The catalog's keys: the department, and the municipality when one is chosen. --}}
                        <input type="hidden" name="departamento" disabled x-bind:disabled="place === ''" x-bind:value="place.split('-')[0]">
                        <input type="hidden" name="municipio" disabled x-bind:disabled="! place.includes('-')" x-bind:value="place.split('-')[1] ?? ''">
                    </div>

                    <div class="grid gap-0.5 border-line px-3 py-2 max-md:border-t md:border-l">
                        <label for="search-size" class="font-label text-xs font-semibold tracking-[0.18em] text-muted uppercase">{{ __('Lot size') }}</label>
                        <select id="search-size" name="tamano" class="min-h-10 w-full rounded-lg border-0 bg-transparent p-0 font-bold text-night focus:ring-[3px] focus:ring-dream focus:ring-offset-2 focus:outline-none">
                            <option value="">{{ __('Any size') }}</option>
                            @foreach (LotSizeRange::all() as $range)
                                <option value="{{ $range->key() }}">{{ $range->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid gap-0.5 border-line px-3 py-2 max-md:border-t md:border-l">
                        <label for="search-budget" class="font-label text-xs font-semibold tracking-[0.18em] text-muted uppercase">{{ __('Budget') }}</label>
                        <select id="search-budget" name="presupuesto" class="min-h-10 w-full rounded-lg border-0 bg-transparent p-0 font-bold text-night focus:ring-[3px] focus:ring-dream focus:ring-offset-2 focus:outline-none">
                            <option value="">{{ __('Any budget') }}</option>
                            @foreach (BudgetRange::all() as $budget)
                                <option value="{{ $budget->key() }}">{{ $budget->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <x-site.button type="submit" class="mt-2 md:mt-0">{{ __('Search') }}</x-site.button>
                </form>
            </x-site.container>
        </section>
    @endif

    <x-site.trust-figures class="mt-12" />

    <section aria-labelledby="home-projects">
        <x-site.container class="py-16">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h2 id="home-projects" class="font-display text-3xl font-black text-night sm:text-5xl">{{ __('Our projects') }}</h2>
                @if ($projects->isNotEmpty())
                    <a href="{{ route('projects.catalog') }}" class="font-bold text-dream" data-test="all-projects">{{ __('See all projects') }}</a>
                @endif
            </div>

            @if ($projects->isEmpty())
                <p class="mt-8 border-y border-line py-12 text-center font-display text-xl font-extrabold text-night">{{ __('There are no published projects yet.') }}</p>
            @else
                <div class="mt-10 grid gap-x-6 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($projects as $project)
                        <x-site.project-card :project="$project" />
                    @endforeach
                </div>
            @endif
        </x-site.container>
    </section>

    <section id="como-comprar" class="scroll-mt-4" aria-labelledby="how-to-buy">
        <x-site.container class="pb-16">
            <div class="border-t border-line pt-16">
                <h2 id="how-to-buy" class="font-display text-3xl font-black text-earth sm:text-5xl">{{ __('Buy your lot in three steps') }}</h2>

                <ol class="mt-10 grid gap-10 md:grid-cols-3">
                    @foreach ([
                        [__('Choose your project'), __('Explore the projects and their available units, with their price and payment plan.')],
                        [__('Visit the land or write to us on WhatsApp'), __('An advisor shows you the lot and answers all your questions.')],
                        [__('Reserve your unit'), __('With the reservation payment, the unit is held for you while you complete the purchase.')],
                    ] as [$step, $text])
                        <li class="border-t-2 border-night pt-6">
                            <span class="font-label text-2xl font-semibold tracking-[0.18em] text-night" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                            <h3 class="mt-3 font-display text-xl font-extrabold text-night">
                                <span class="sr-only">{{ __('Step :number:', ['number' => $loop->iteration]) }}</span>
                                {{ $step }}
                            </h3>
                            <p class="mt-2 text-muted">{{ $text }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </x-site.container>
    </section>

    @if ($showVisitBlock)
        <section id="visite-el-terreno" class="scroll-mt-4" aria-labelledby="walk-the-land" data-test="walk-the-land">
            <x-site.container class="pb-16">
                <div class="grid gap-8 rounded-[28px] bg-night p-6 text-white sm:p-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,28rem)] lg:gap-12">
                    <div class="grid content-start justify-items-start gap-4">
                        <h2 id="walk-the-land" class="font-display text-3xl font-black text-white sm:text-5xl">{{ __('Walk the land before you decide') }}</h2>
                        <p class="max-w-lg text-lg text-white/80">{{ __('Visit the project with an advisor: see the lots, the roads and the views, and ask everything on site.') }}</p>
                        <x-site.general-whatsapp class="mt-2" />
                    </div>

                    @if ($hasVisitForm)
                        <livewire:site.visit-request />
                    @endif
                </div>
            </x-site.container>
        </section>
    @endif
</x-layouts::site>
