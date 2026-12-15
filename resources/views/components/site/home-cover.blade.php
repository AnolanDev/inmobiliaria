{{--
    The home page cover: the featured projects in the manual order, or the
    first project of that order (Project::homeCovers()). Each slide is the
    cover photo with the project's name and place.

    With several, a carousel (coverCarousel, Alpine and CSS): it moves on
    every 7 seconds and pauses while a mouse is over it, while the keyboard
    focus is inside and while the tab is hidden; dots to choose a slide and
    a pause and play button (WCAG 2.2.2). Choosing a dot, tapping the photo
    or swiping it stops the rotation until "play", which resumes it even
    with the mouse or the focus still inside. The slides
    take only vertical panning from the browser (touch-action: pan-y), so a
    horizontal swipe changes the slide without locking the page scroll.
    Without motion (prefers-reduced-motion) it does not fade and starts
    stopped: it only moves if the visitor presses "play". Screen readers: a region "carrusel" with a group "2 of 3" per
    slide; hidden slides are inert, and slide changes are announced only
    while the rotation is stopped. Only the first photo has high priority;
    the others get their address once the page has loaded, one before it
    shows (stacked slides are all on screen, so loading="lazy" alone would
    not hold them back). Without JavaScript, only the first slide.
--}}
@props(['projects'])

@php
    $total = $projects->count();
    $rotates = $total > 1;
@endphp

<section
    @if ($rotates)
        x-data="coverCarousel({{ $total }})"
        x-on:pointerenter="pointerEnter($event)"
        x-on:pointerleave="pointerLeave()"
        x-on:focusin="focusIn($event)"
        x-on:focusout="focusOut($event)"
        aria-roledescription="{{ __('carousel') }}"
        aria-label="{{ __('Featured projects') }}"
    @else
        aria-label="{{ __('Featured project') }}"
    @endif
    class="relative overflow-hidden rounded-[28px] bg-sand"
    data-test="home-cover-slides"
>
    <div
        class="grid touch-pan-y"
        @if ($rotates)
            aria-live="off"
            x-bind:aria-live="playing ? 'off' : 'polite'"
            x-on:touchstart.passive="touchStart($event)"
            x-on:touchend.passive="touchEnd($event)"
        @endif
    >
        @foreach ($projects as $index => $project)
            <div
                class="relative col-start-1 row-start-1 transition-[opacity,visibility] duration-700 ease-out motion-reduce:transition-none {{ $index === 0 ? '' : 'invisible opacity-0' }}"
                @if ($rotates)
                    role="group"
                    aria-roledescription="{{ __('slide') }}"
                    aria-label="{{ __(':position of :total', ['position' => $index + 1, 'total' => $total]) }}"
                    @if ($index > 0) inert @endif
                    x-bind:inert="current !== {{ $index }}"
                    x-bind:class="{ 'invisible opacity-0': current !== {{ $index }} }"
                @endif
                data-test="cover-slide"
            >
                @if ($project->cover === null)
                    <div class="aspect-[4/5] w-full sm:aspect-[16/9] lg:aspect-[21/9]"></div>
                @elseif ($index === 0)
                    <x-site.cover-photo :photo="$project->cover" :alt="$project->name" :priority="true" />
                @else
                    {{-- Only once the carousel asks for it (see coverCarousel). --}}
                    <div class="aspect-[4/5] w-full sm:aspect-[16/9] lg:aspect-[21/9]" x-show="! warmed.includes({{ $index }})"></div>
                    <template x-if="warmed.includes({{ $index }})">
                        <x-site.cover-photo :photo="$project->cover" :alt="$project->name" />
                    </template>
                @endif

                <a href="{{ route('site.project', $project->slug) }}" class="absolute top-4 left-4 max-w-[calc(100%-2rem)] rounded-full bg-white/95 px-4 py-2 text-sm font-bold text-night no-underline shadow-sm hover:text-dream sm:top-6 sm:left-6" data-test="home-cover-project">
                    {{ $project->name }}@if ($project->municipality !== null)<span class="font-normal text-muted"> · {{ $project->municipality->name }}</span>@endif
                </a>
            </div>
        @endforeach
    </div>

    @if ($rotates)
        {{-- Above the search, which overlaps the bottom of the photo. --}}
        <div class="absolute right-4 bottom-20 flex items-center gap-0.5 rounded-full bg-white/95 p-1 shadow-sm sm:right-6 sm:bottom-16" data-test="cover-controls">
            <button
                type="button"
                x-on:click="toggle()"
                aria-label="{{ __('Pause the carousel') }}"
                x-bind:aria-label="playing ? @js(__('Pause the carousel')) : @js(__('Play the carousel'))"
                class="inline-flex size-10 items-center justify-center rounded-full text-night hover:text-dream focus-visible:ring-[3px] focus-visible:ring-dream focus-visible:outline-none"
                data-test="cover-play"
            >
                <flux:icon.pause variant="mini" x-show="playing" />
                <flux:icon.play variant="mini" x-show="! playing" style="display: none" />
            </button>

            @foreach ($projects as $index => $project)
                <button
                    type="button"
                    x-on:click="choose({{ $index }})"
                    @if ($index === 0) aria-current="true" @endif
                    x-bind:aria-current="current === {{ $index }} ? 'true' : null"
                    aria-label="{{ __('Show :position of :total: :name', ['position' => $index + 1, 'total' => $total, 'name' => $project->name]) }}"
                    class="group inline-flex size-8 items-center justify-center rounded-full focus-visible:ring-[3px] focus-visible:ring-dream focus-visible:outline-none"
                    data-test="cover-dot"
                >
                    <span class="block h-2.5 w-2.5 rounded-full bg-night/30 transition-all motion-reduce:transition-none group-hover:bg-night/60 group-aria-[current=true]:w-6 group-aria-[current=true]:bg-dream"></span>
                </button>
            @endforeach
        </div>
    @endif
</section>
