{{--
    The project's photo viewer: a <dialog> that opens on the window event
    "open-photo-viewer" (the gallery sends it with the photo's position).
    One large photo at a time, the previous and next buttons (also the arrow
    keys) and the thumbnails. Everything inside a <template>: nothing is
    requested before the click, and once open, only the photo on screen
    and the thumbnails (the hidden large photos are lazy).
--}}
@props(['project'])

@php
    $photos = $project->photos->sortByDesc('is_cover')->values();
    $total = $photos->count();
    $label = __('Photos of :name', ['name' => $project->name]);
@endphp

@if ($total > 0)
    <div
        x-data="{ open: false, active: 0, total: {{ $total }} }"
        x-on:open-photo-viewer.window="active = $event.detail; open = true; $nextTick(() => $refs.dialog.showModal())"
        {{ $attributes }}
    >
        <dialog
            x-ref="dialog"
            x-on:close="open = false"
            x-on:click.self="$refs.dialog.close()"
            x-on:keydown.left="active = (active + total - 1) % total"
            x-on:keydown.right="active = (active + 1) % total"
            class="m-auto max-h-[100dvh] w-full max-w-5xl bg-transparent p-2 backdrop:bg-night/90 sm:p-4"
            aria-label="{{ $label }}"
            data-test="photo-viewer"
        >
            <template x-if="open">
                <div class="grid gap-3 rounded-[20px] bg-night p-3 text-white sm:p-4">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-bold text-white/80" aria-live="polite" x-text="@js(__('Photo :number of :total', ['total' => $total])).replace(':number', active + 1)"></p>
                        <form method="dialog">
                            <button type="submit" class="inline-flex size-11 items-center justify-center rounded-full text-white hover:bg-white/10 focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout" aria-label="{{ __('Close') }}">
                                <flux:icon.x-mark />
                            </button>
                        </form>
                    </div>

                    <div class="relative">
                        @foreach ($photos as $photo)
                            <img
                                src="{{ $photo->webUrl() }}"
                                width="{{ $photo->width }}"
                                height="{{ $photo->height }}"
                                alt="{{ $photo->alt !== '' ? $photo->alt : $project->name }}"
                                loading="lazy"
                                decoding="async"
                                x-show="active === {{ $loop->index }}"
                                class="mx-auto max-h-[70dvh] w-auto rounded-xl object-contain"
                                wire:key="viewer-{{ $photo->id }}"
                            >
                        @endforeach

                        @if ($total > 1)
                            <button type="button" x-on:click="active = (active + total - 1) % total" class="absolute top-1/2 left-2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-night hover:bg-white focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout" aria-label="{{ __('Previous photo') }}">
                                <flux:icon.chevron-left />
                            </button>
                            <button type="button" x-on:click="active = (active + 1) % total" class="absolute top-1/2 right-2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-night hover:bg-white focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout" aria-label="{{ __('Next photo') }}">
                                <flux:icon.chevron-right />
                            </button>
                        @endif
                    </div>

                    @if ($total > 1)
                        <ul class="flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('Photos') }}">
                            @foreach ($photos as $photo)
                                <li class="shrink-0" wire:key="viewer-thumb-{{ $photo->id }}">
                                    <button
                                        type="button"
                                        x-on:click="active = {{ $loop->index }}"
                                        x-bind:aria-current="active === {{ $loop->index }}"
                                        x-bind:class="active === {{ $loop->index }} ? 'ring-[3px] ring-sprout' : 'opacity-70 hover:opacity-100'"
                                        class="block overflow-hidden rounded-lg focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-white"
                                        aria-label="{{ __('Show photo :number of :total', ['number' => $loop->iteration, 'total' => $total]) }}"
                                    >
                                        <img src="{{ $photo->thumbUrl() }}" alt="" width="96" height="64" loading="lazy" decoding="async" class="h-16 w-24 object-cover">
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </template>
        </dialog>
    </div>
@endif
