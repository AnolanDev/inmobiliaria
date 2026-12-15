{{-- A unit's public status: always color and text, never color alone. --}}
@props(['status'])

@use('App\Enums\PublicUnitStatus')

<span {{ $attributes->class([
    'inline-flex items-center rounded-full px-3 py-1 text-sm font-bold whitespace-nowrap',
    match ($status) {
        PublicUnitStatus::Available => 'bg-badge-available text-badge-available-text',
        PublicUnitStatus::Reserved => 'bg-badge-reserved text-badge-reserved-text',
        PublicUnitStatus::Sold => 'bg-night text-white',
        PublicUnitStatus::Unavailable => 'border-2 border-dotted border-badge-unavailable-border bg-badge-unavailable text-muted',
    },
]) }} data-test="unit-badge">{{ $status->label() }}</span>
