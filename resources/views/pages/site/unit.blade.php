{{--
    A unit of a published project after design v2.

    - Photo: the project's cover. On phones and tablets, across the whole
      width with the content in a rounded sheet that rises over it; on
      desktop, a band lower than the project page's photos. Without cover,
      neither photo nor sheet. Both images go with the same src, srcset and
      sizes, so the browser downloads one.
    - The big price with its calculation (area × value per m², rounded to
      the nearest thousand: App\Support\UnitPrice), only for available and
      reserved units; the payment plan with its proportion bar only for an
      available one.
    - "¿Este es su lote?": WhatsApp ("Separar por WhatsApp" while it is
      available) and the visit form with the unit (only with a published
      privacy policy). For a unit that is not available, the same block is
      "¿Busca un lote en este proyecto?" and asks about the project's other
      units. Its text names only the channels there are; with neither, no
      block. It is the only thing in the aside, which on desktop stays in
      place while scrolling only if it fits the window; without it, the main
      column takes the whole width.
    - "El precio incluye", from the project, only with data.
    - After the two columns, across the whole width: the advisors and
      "Volver al proyecto". The document order is the reading order on
      every screen (no order-* classes): on phones, "¿Este es su lote?"
      comes right after the plan and what the price includes.
    - The phone bar steps aside while a block with WhatsApp is in view.
--}}
@use('App\Enums\PublicUnitStatus')
@use('App\Support\Format')
@use('App\Support\WhatsAppLink')

@php
    $name = __(':type :code', ['type' => $unit->type->label(), 'code' => $unit->code]);
    $isAvailable = $status === PublicUnitStatus::Available;
    $message = $isAvailable
        ? __('Hello, I want to reserve unit :code of the project :project.', ['code' => $unit->code, 'project' => $project->name])
        : __('Hello, I am interested in unit :code of the project :project.', ['code' => $unit->code, 'project' => $project->name]);
    // The first advisor of the project with WhatsApp, or else the site's general number.
    $whatsappNumber = $advisors->first(fn ($advisor) => $advisor->whatsapp !== null)?->whatsapp
        ?? \App\Models\SiteSetting::current()->whatsapp_number;
    $hasVisitForm = \App\Models\PrivacyPolicy::current() !== null;
    $hasYourLot = $hasVisitForm || $whatsappNumber !== null;
    $yourLotText = match (true) {
        $isAvailable && $hasVisitForm && $whatsappNumber !== null => __('Visit it with an advisor before reserving it, or write to us on WhatsApp.'),
        $isAvailable && $hasVisitForm => __('Visit it with an advisor before reserving it.'),
        $isAvailable => __('Write to us on WhatsApp to reserve it.'),
        $hasVisitForm && $whatsappNumber !== null => __('Ask about other units of the project: visit it with an advisor or write to us on WhatsApp.'),
        $hasVisitForm => __('Ask about other units of the project: visit it with an advisor.'),
        default => __('Ask about other units of the project: write to us on WhatsApp.'),
    };
    $projectUrl = route('site.project', $project->slug);
    $place = $project->municipality === null ? null : $project->municipality->name.', '.$project->municipality->department->name;
    $cover = $project->cover;
    $thumbWidth = config()->integer('media.photos.thumb_width');
    $metaDescription = $status->showsPrice()
        ? __(':unit of :area in :project: :price.', ['unit' => $name, 'area' => Format::area($unit->area_m2), 'project' => $project->name, 'price' => Format::money($unit->price)])
        : __(':unit of :area in :project.', ['unit' => $name, 'area' => Format::area($unit->area_m2), 'project' => $project->name]);
@endphp

<x-layouts::site :title="$name.' - '.$project->name" :description="$metaDescription" :image="$cover?->webUrl()" :visit-form="true">
    @if ($cover !== null)
        @php
            $coverAttributes = [
                'src' => $cover->webUrl(),
                'srcset' => $cover->width > $thumbWidth ? $cover->thumbUrl().' '.$thumbWidth.'w, '.$cover->webUrl().' '.$cover->width.'w' : null,
                'sizes' => $cover->width > $thumbWidth ? '(min-width: 1152px) 1088px, 100vw' : null,
            ];
        @endphp
        <div class="bg-sand lg:hidden" data-test="unit-hero">
            <img
                src="{{ $coverAttributes['src'] }}"
                @if ($coverAttributes['srcset'] !== null) srcset="{{ $coverAttributes['srcset'] }}" sizes="{{ $coverAttributes['sizes'] }}" @endif
                width="{{ $cover->width }}"
                height="{{ $cover->height }}"
                alt="{{ $cover->alt !== '' ? $cover->alt : $project->name }}"
                fetchpriority="high"
                decoding="async"
                class="aspect-[4/3] h-auto w-full object-cover sm:aspect-[16/9]"
            >
        </div>
    @endif

    <div @class(['relative bg-white', '-mt-8 rounded-t-[28px] lg:mt-0 lg:rounded-none' => $cover !== null]) data-test="unit-sheet">
        <x-site.container class="grid gap-8 pt-6 lg:pt-8">
            <x-site.breadcrumbs :items="[[__('Home'), route('home')], [__('Projects'), route('projects.catalog')], [$project->name, $projectUrl], [$name, null]]" />

            @if ($cover !== null)
                <div class="hidden overflow-hidden rounded-[28px] bg-sand lg:block" data-test="unit-banner">
                    <img
                        src="{{ $coverAttributes['src'] }}"
                        @if ($coverAttributes['srcset'] !== null) srcset="{{ $coverAttributes['srcset'] }}" sizes="{{ $coverAttributes['sizes'] }}" @endif
                        width="{{ $cover->width }}"
                        height="{{ $cover->height }}"
                        alt="{{ $cover->alt !== '' ? $cover->alt : $project->name }}"
                        fetchpriority="high"
                        decoding="async"
                        class="h-64 w-full object-cover"
                    >
                </div>
            @endif
        </x-site.container>

        {{-- The document order is the reading order on every screen: the unit, "¿Este es su lote?", then the advisors and the way back. --}}
        <x-site.container @class(['grid gap-14 pt-8 lg:gap-16', 'lg:grid-cols-[minmax(0,1fr)_22rem]' => $hasYourLot]) data-test="unit-columns">
            <div class="grid min-w-0 content-start gap-12">
                <header class="grid gap-3">
                    <x-site.label class="text-leaf">
                        <a href="{{ $projectUrl }}" class="no-underline hover:underline">{{ $project->name }}</a>@if ($place !== null) · {{ $place }}@endif
                    </x-site.label>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <h1 class="font-display text-[38px] leading-[1.05] font-black tracking-tight text-night lg:text-[72px]">{{ $name }}</h1>
                        <x-site.badge :status="$status" />
                    </div>
                </header>

                @if ($status->showsPrice())
                    <div class="grid gap-2 border-y border-line py-6" data-test="unit-price-block">
                        <p class="font-label text-sm font-semibold tracking-[0.18em] text-muted uppercase">{{ __('Price') }}</p>
                        <p class="font-display text-5xl leading-none font-black text-dream lg:text-6xl" data-test="unit-price">{{ Format::money($unit->price) }}</p>
                        <p class="text-lg text-night" data-test="unit-price-calculation">
                            {{ Format::area($unit->area_m2) }} × <span data-test="unit-price-per-m2">{{ Format::money($unit->price_per_m2) }}</span> {{ __('per m², rounded to the nearest thousand') }}
                        </p>
                    </div>
                @else
                    <dl class="grid gap-1 border-y border-line py-6">
                        <dt class="font-label text-sm font-semibold tracking-[0.18em] text-muted uppercase">{{ __('Area') }}</dt>
                        <dd class="font-display text-3xl font-black text-night">{{ Format::area($unit->area_m2) }}</dd>
                    </dl>
                @endif

                @if (filled($unit->description))
                    <p class="text-lg leading-relaxed text-night">{!! nl2br(e($unit->description)) !!}</p>
                @endif

                @if ($isAvailable && $plan !== null)
                    <x-site.payment-plan :plan="$plan" :percent="$project->down_payment_percent" />
                @elseif ($status === PublicUnitStatus::Reserved)
                    <div class="rounded-[20px] bg-sand p-6" data-test="unit-unavailable">
                        <p class="font-bold text-night">{{ __('This unit is reserved.') }}</p>
                        <p class="mt-2 text-muted">{{ __('Ask about other units of the project.') }}</p>
                        <a href="{{ $projectUrl }}?estado=available" class="mt-3 inline-block font-bold text-dream underline">{{ __('See the available units') }}</a>
                    </div>
                @elseif (! $isAvailable)
                    <div class="rounded-[20px] bg-sand p-6" data-test="unit-unavailable">
                        <p class="font-bold text-night">{{ __('This unit is not for sale.') }}</p>
                        <a href="{{ $projectUrl }}?estado=available" class="mt-3 inline-block font-bold text-dream underline">{{ __('See the available units') }}</a>
                    </div>
                @endif

                @if ($project->priceInclusions->isNotEmpty())
                    <section aria-labelledby="price-includes" class="grid gap-4" data-test="unit-price-inclusions">
                        <h2 id="price-includes" class="font-display text-3xl font-black text-night">{{ __('The price includes') }}</h2>
                        <x-site.price-inclusions :inclusions="$project->priceInclusions" />
                    </section>
                @endif
            </div>

            @if ($hasYourLot)
                <aside x-data="stickyIfFits" x-bind:class="fits ? 'lg:sticky lg:top-6' : ''" class="lg:self-start" data-test="unit-aside">
                    <section id="este-es-su-lote" aria-labelledby="your-lot" class="grid scroll-mt-6 gap-4" data-test="your-lot">
                        <h2 id="your-lot" class="font-display text-3xl font-black text-night">{{ $isAvailable ? __('Is this your lot?') : __('Looking for a lot in this project?') }}</h2>
                        <p class="text-muted">{{ $yourLotText }}</p>
                        @if ($whatsappNumber !== null)
                            <x-site.button
                                variant="whatsapp"
                                class="w-full"
                                :href="WhatsAppLink::to($whatsappNumber, $message)"
                                target="_blank"
                                rel="noopener noreferrer"
                                :data-test="$isAvailable ? 'reserve-on-whatsapp' : 'unit-whatsapp'"
                            >{{ $isAvailable ? __('Reserve on WhatsApp') : __('Write on WhatsApp') }}</x-site.button>
                        @endif
                        <livewire:site.visit-request :project-id="$project->id" :unit-id="$unit->id" :on-night="true" />
                    </section>
                </aside>
            @endif
        </x-site.container>

        <x-site.container class="grid gap-12 pt-14 pb-16">
            <x-site.advisor-contacts :advisors="$advisors" :message="$message" />

            <a href="{{ $projectUrl }}" class="justify-self-start font-bold text-dream underline" data-test="back-to-project">{{ __('Back to :project', ['project' => $project->name]) }}</a>
        </x-site.container>
    </div>

    <x-site.mobile-bar
        :number="$whatsappNumber"
        :message="$message"
        :label="$isAvailable ? __('Reserve on WhatsApp') : __('Write on WhatsApp')"
    />
</x-layouts::site>
