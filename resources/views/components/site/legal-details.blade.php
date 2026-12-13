{{--
    "Seguridad jurídica": the deed, the subdivision license and what the
    price includes; each line only with data. A deed in process must never
    sound like a deed already handed over: it says it is being processed
    and that the advisor tells in which stage (wording approved on
    2026-12-12). "Other" shows the administrator's own text.
--}}
@props(['project'])

@use('App\Enums\DeedType')
@use('App\Support\Format')

@php($hasLicense = $project->subdivision_license_number !== null || $project->subdivision_license_date !== null)

<div {{ $attributes->class('grid gap-6') }}>
    @if ($project->deedLabel() !== null || $hasLicense)
        <dl class="grid gap-x-8 sm:grid-cols-2">
            @if ($project->deedLabel() !== null)
                <div class="flex items-start gap-3 border-t border-line py-4" data-test="legal-deed">
                    <flux:icon.shield-check class="mt-0.5 size-6 shrink-0 text-leaf" />
                    <div class="grid gap-1">
                        <dt class="font-label text-xs font-semibold tracking-[0.18em] text-muted uppercase">{{ __('Deed') }}</dt>
                        <dd class="text-night">
                            @if ($project->deed_type === DeedType::InProcess)
                                <strong>{{ __('Deed in process') }}:</strong> {{ __('the individual deed of each lot is being processed. Your advisor will tell you what stage it is at.') }}
                            @else
                                <span class="font-bold">{{ $project->deedLabel() }}</span>
                            @endif
                        </dd>
                    </div>
                </div>
            @endif
            @if ($hasLicense)
                <div class="flex items-start gap-3 border-t border-line py-4" data-test="legal-license">
                    <flux:icon.document-check class="mt-0.5 size-6 shrink-0 text-leaf" />
                    <div class="grid gap-1">
                        <dt class="font-label text-xs font-semibold tracking-[0.18em] text-muted uppercase">{{ __('Subdivision license') }}</dt>
                        <dd class="text-night">
                            @if ($project->subdivision_license_number !== null)
                                <span class="block font-bold">{{ $project->subdivision_license_number }}</span>
                            @endif
                            @if ($project->subdivision_license_date !== null)
                                <span class="block text-muted">{{ __('Issued on :date', ['date' => Format::calendarDate($project->subdivision_license_date)]) }}</span>
                            @endif
                        </dd>
                    </div>
                </div>
            @endif
        </dl>
    @endif

    @if ($project->priceInclusions->isNotEmpty())
        <div class="grid gap-3">
            <h3 class="font-display text-lg font-extrabold text-night">{{ __('The price includes') }}</h3>
            <x-site.price-inclusions :inclusions="$project->priceInclusions" />
        </div>
    @endif
</div>
