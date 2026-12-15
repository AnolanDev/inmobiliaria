{{--
    The project's video. A YouTube (youtube-nocookie) or Vimeo (dnt=1) player
    is created only after a click, and an uploaded .mp4 loads nothing until
    it plays: no request to a third party before the visitor asks.
--}}
@props(['project'])

@php
    $link = $project->videoLink();
    $videoUrl = $project->videoUrl();
    $posterUrl = $project->videoPosterUrl();
@endphp

@if ($link !== null)
    <div x-data="{ playing: false, embedUrl: @js($link->embedUrl()) }" {{ $attributes->class('aspect-video w-full overflow-hidden rounded-[20px] bg-night') }} data-test="video">
        <button
            type="button"
            x-show="! playing"
            x-on:click="playing = true"
            class="group relative flex size-full items-center justify-center focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout"
        >
            @if ($posterUrl !== null)
                <img src="{{ $posterUrl }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 size-full object-cover opacity-70">
            @endif
            <span class="relative inline-flex min-h-12 items-center gap-2 rounded-full bg-dream px-6 font-bold text-white group-hover:bg-night">
                <flux:icon.play variant="solid" class="size-5" />
                {{ __('Play video') }}
            </span>
        </button>
        <template x-if="playing">
            <iframe
                x-bind:src="embedUrl"
                class="size-full"
                allow="autoplay; fullscreen; picture-in-picture"
                allowfullscreen
                referrerpolicy="strict-origin-when-cross-origin"
                title="{{ __('Video of :name', ['name' => $project->name]) }}"
            ></iframe>
        </template>
    </div>
@elseif ($videoUrl !== null)
    <video
        src="{{ $videoUrl }}"
        @if ($posterUrl !== null) poster="{{ $posterUrl }}" @endif
        controls
        preload="none"
        {{ $attributes->class('aspect-video w-full rounded-[20px] bg-night') }}
        data-test="video"
    ></video>
@endif
