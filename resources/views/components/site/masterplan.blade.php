{{--
    The project's masterplan: its thumbnail, and the large image in a
    <dialog> after a click (the large file is requested only then).
--}}
@props(['project'])

@php($alt = __('Site plan of :name', ['name' => $project->name]))

<div x-data="{ open: false }" {{ $attributes }}>
    <button
        type="button"
        class="group block w-full overflow-hidden rounded-[20px] bg-sand text-start focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-sprout focus-visible:ring-offset-2 focus-visible:ring-offset-night"
        x-on:click="open = true; $nextTick(() => $refs.dialog.showModal())"
        aria-haspopup="dialog"
    >
        <img
            src="{{ $project->masterplanThumbUrl() }}"
            alt="{{ $alt }}"
            class="w-full transition group-hover:opacity-90"
            loading="lazy"
            @if ($project->masterplan_width && $project->masterplan_height) width="{{ $project->masterplan_width }}" height="{{ $project->masterplan_height }}" @endif
        />
        <span class="flex items-center gap-2 px-4 py-3 text-sm font-bold text-dream"><flux:icon.magnifying-glass-plus variant="mini" />{{ __('Enlarge site plan') }}</span>
    </button>

    <dialog
        x-ref="dialog"
        x-on:close="open = false"
        x-on:click.self="$refs.dialog.close()"
        class="m-auto max-h-[95vh] max-w-[95vw] rounded-2xl bg-white p-2 backdrop:bg-night/80"
        aria-label="{{ $alt }}"
    >
        <form method="dialog" class="flex justify-end">
            <button type="submit" class="rounded-full p-2 text-night hover:bg-sand" aria-label="{{ __('Close') }}">
                <flux:icon.x-mark />
            </button>
        </form>
        <template x-if="open">
            <img src="{{ $project->masterplanUrl() }}" alt="{{ $alt }}" class="max-h-[85vh] w-auto" />
        </template>
    </dialog>
</div>
