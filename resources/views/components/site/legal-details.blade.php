{{-- "Legal certainty": the deed, the subdivision license and what the price includes; each line only with data. --}}
@props(['project'])

@use('App\Support\Format')

<div {{ $attributes->class('space-y-4') }}>
    @if ($project->deedLabel() !== null || $project->subdivision_license_number !== null || $project->subdivision_license_date !== null)
        <dl class="grid gap-4 sm:grid-cols-2">
            @if ($project->deedLabel() !== null)
                <div class="rounded-xl border border-line px-4 py-3">
                    <dt class="text-sm text-muted">{{ __('Deed') }}</dt>
                    <dd class="font-bold text-night">{{ $project->deedLabel() }}</dd>
                </div>
            @endif
            @if ($project->subdivision_license_number !== null || $project->subdivision_license_date !== null)
                <div class="rounded-xl border border-line px-4 py-3">
                    <dt class="text-sm text-muted">{{ __('Subdivision license') }}</dt>
                    <dd class="font-bold text-night">
                        {{ $project->subdivision_license_number }}
                        @if ($project->subdivision_license_date !== null)
                            <span class="block text-sm font-normal text-muted">{{ __('Issued on :date', ['date' => Format::calendarDate($project->subdivision_license_date)]) }}</span>
                        @endif
                    </dd>
                </div>
            @endif
        </dl>
    @endif

    @if ($project->priceInclusions->isNotEmpty())
        <div data-test="price-inclusions">
            <h3 class="font-bold text-night">{{ __('The price includes') }}</h3>
            <ul class="mt-2 space-y-1">
                @foreach ($project->priceInclusions as $inclusion)
                    <li class="flex items-start gap-2 text-night" wire:key="inclusion-{{ $inclusion->id }}">
                        <flux:icon.check variant="mini" class="mt-0.5 shrink-0 text-leaf" />
                        <span>{{ $inclusion->label }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
