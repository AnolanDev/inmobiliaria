{{-- A unit of a published project: its price and payment plan only while it is available. --}}
@use('App\Enums\PublicUnitStatus')
@use('App\Support\Format')
@use('App\Support\WhatsAppLink')

@php
    $name = __(':type :code', ['type' => $unit->type->label(), 'code' => $unit->code]);
    $message = $status === PublicUnitStatus::Available
        ? __('Hello, I want to reserve unit :code of the project :project.', ['code' => $unit->code, 'project' => $project->name])
        : __('Hello, I am interested in unit :code of the project :project.', ['code' => $unit->code, 'project' => $project->name]);
    // The first advisor of the project with WhatsApp, or else the site's general number.
    $whatsappNumber = $advisors->first(fn ($advisor) => $advisor->whatsapp !== null)?->whatsapp
        ?? \App\Models\SiteSetting::current()->whatsapp_number;
    $projectUrl = route('site.project', $project->slug);
    $metaDescription = $status->showsPrice()
        ? __(':unit of :area in :project: :price.', ['unit' => $name, 'area' => Format::area($unit->area_m2), 'project' => $project->name, 'price' => Format::money($unit->price)])
        : __(':unit of :area in :project.', ['unit' => $name, 'area' => Format::area($unit->area_m2), 'project' => $project->name]);
@endphp

<x-layouts::site :title="$name.' - '.$project->name" :description="$metaDescription" :image="$project->cover?->webUrl()" :visit-form="true">
    <x-site.container class="py-6">
        <x-site.breadcrumbs :items="[[__('Home'), route('home')], [__('Projects'), route('projects.catalog')], [$project->name, $projectUrl], [$name, null]]" />
    </x-site.container>

    <x-site.container class="grid gap-10 pb-14 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-8">
            <header class="space-y-3">
                <x-site.label class="text-leaf">{{ $project->name }}</x-site.label>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="font-display text-4xl leading-tight font-black text-night">{{ $name }}</h1>
                    <x-site.badge :status="$status" />
                </div>
                @if ($project->municipality !== null)
                    <p class="text-lg text-muted">{{ $project->municipality->name }}, {{ $project->municipality->department->name }}</p>
                @endif
            </header>

            <dl class="grid gap-4 rounded-[20px] border border-line bg-white p-6 sm:grid-cols-3">
                <div>
                    <dt class="text-sm text-muted">{{ __('Area') }}</dt>
                    <dd class="font-display text-xl font-extrabold text-night">{{ Format::area($unit->area_m2) }}</dd>
                </div>
                @if ($status->showsPrice())
                    <div>
                        <dt class="text-sm text-muted">{{ __('Value per m²') }}</dt>
                        <dd class="font-display text-xl font-extrabold text-night" data-test="unit-price-per-m2">{{ Format::money($unit->price_per_m2) }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-muted">{{ __('Price') }}</dt>
                        <dd class="font-display text-2xl font-extrabold text-dream" data-test="unit-price">{{ Format::money($unit->price) }}</dd>
                    </div>
                @endif
            </dl>

            @if (filled($unit->description))
                <p class="text-lg leading-relaxed text-night">{!! nl2br(e($unit->description)) !!}</p>
            @endif

            @if ($status === PublicUnitStatus::Available && $plan !== null)
                <x-site.payment-plan :plan="$plan" :percent="$project->down_payment_percent" />
            @elseif ($status === PublicUnitStatus::Reserved)
                <div class="rounded-[20px] border border-line bg-sand p-6" data-test="unit-unavailable">
                    <p class="font-bold text-night">{{ __('This unit is reserved.') }}</p>
                    <p class="mt-2 text-muted">{{ __('Ask about other units of the project.') }}</p>
                    <a href="{{ $projectUrl }}?estado=available" class="mt-3 inline-block font-bold text-dream underline">{{ __('See the available units') }}</a>
                </div>
            @elseif ($status !== PublicUnitStatus::Available)
                <div class="rounded-[20px] border border-line bg-sand p-6" data-test="unit-unavailable">
                    <p class="font-bold text-night">{{ __('This unit is not for sale.') }}</p>
                    <a href="{{ $projectUrl }}?estado=available" class="mt-3 inline-block font-bold text-dream underline">{{ __('See the available units') }}</a>
                </div>
            @endif
        </div>

        <aside class="space-y-6 lg:sticky lg:top-6 lg:self-start">
            @if ($status === PublicUnitStatus::Available && $whatsappNumber !== null)
                <x-site.button
                    variant="whatsapp"
                    class="w-full"
                    :href="WhatsAppLink::to($whatsappNumber, $message)"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-test="reserve-on-whatsapp"
                >{{ __('Reserve on WhatsApp') }}</x-site.button>
            @endif

            <livewire:site.visit-request :project-id="$project->id" :unit-id="$unit->id" />
            <x-site.advisor-contacts :advisors="$advisors" :message="$message" />

            <a href="{{ $projectUrl }}" class="inline-block font-bold text-dream underline">{{ __('Back to :project', ['project' => $project->name]) }}</a>
        </aside>
    </x-site.container>

    <x-site.whatsapp-bar
        :number="$whatsappNumber"
        :message="$message"
        :label="$status === PublicUnitStatus::Available ? __('Reserve on WhatsApp') : __('Write on WhatsApp')"
    />
</x-layouts::site>
