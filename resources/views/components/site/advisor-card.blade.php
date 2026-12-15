{{--
    An advisor on the advisors page ("Nuestro equipo"): the vertical
    portrait (4:5, cropped from the top; without one, the initial on sand
    in the same frame), the name, the published projects they attend (in
    the site's order, each linked to its page) and the contact buttons
    (x-site.advisor-actions). Featured advisors get a larger card. Never the
    number or the address as text, whether the advisor is internal or
    external, nor their social networks.
--}}
@props(['advisor', 'featured' => false])

@php
    $message = __('Hello, :name, I would like information about your projects.', ['name' => $advisor->name]);
    $titleId = 'advisor-'.$advisor->id;
@endphp

<article aria-labelledby="{{ $titleId }}" @class(['flex h-full flex-col gap-4', 'lg:gap-5' => $featured]) data-test="{{ $featured ? 'advisor-card-featured' : 'advisor-card' }}">
    <div class="aspect-[4/5] overflow-hidden rounded-[20px] bg-sand">
        @if ($advisor->photoUrl() !== null)
            <img
                src="{{ $advisor->photoUrl() }}"
                alt=""
                width="{{ config()->integer('media.advisors.photo_width') }}"
                height="{{ config()->integer('media.advisors.photo_height') }}"
                loading="lazy"
                decoding="async"
                class="size-full object-cover object-top"
            >
        @else
            <span class="flex size-full items-center justify-center font-display text-7xl font-black text-night" aria-hidden="true">{{ mb_strtoupper(mb_substr($advisor->name, 0, 1)) }}</span>
        @endif
    </div>

    <div class="grid gap-2">
        <h2 id="{{ $titleId }}" @class(['font-display font-black text-night', 'text-3xl' => $featured, 'text-2xl' => ! $featured])>{{ $advisor->name }}</h2>

        @if ($advisor->projects->isNotEmpty())
            <p class="text-muted" data-test="advisor-projects">
                {{ __('Attends:') }}
                @foreach ($advisor->projects as $project)
                    <a href="{{ route('site.project', $project->slug) }}" class="font-bold text-dream underline">{{ $project->name }}</a>@if (! $loop->last), @endif
                @endforeach
            </p>
        @endif
    </div>

    <x-site.advisor-actions :advisor="$advisor" :message="$message" :stacked="true" class="mt-auto" />
</article>
