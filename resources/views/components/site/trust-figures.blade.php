{{-- The trust figures of the site settings, in their order; nothing (not even the given spacing) without figures. --}}
@php($figures = \App\Models\SiteFigure::query()->orderBy('sort_order')->get())

@if ($figures->isNotEmpty())
    <section {{ $attributes->class('border-y border-line bg-white') }} aria-label="{{ __('Figures') }}" data-test="trust-figures">
        <x-site.container class="py-10">
            <dl class="grid grid-cols-2 gap-8 md:grid-cols-4">
                @foreach ($figures as $figure)
                    <div class="flex flex-col-reverse gap-1" wire:key="figure-{{ $figure->id }}">
                        <dt class="text-muted">{{ $figure->label }}</dt>
                        <dd class="font-display text-4xl font-black text-night">{{ $figure->value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-site.container>
    </section>
@endif
