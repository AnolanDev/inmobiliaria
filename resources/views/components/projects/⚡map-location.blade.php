<?php

use App\Actions\Projects\SetProjectMapLocation;
use App\Models\Project;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * A project's point on the map. Administrators and editors click the map
 * (or type the coordinates) and save; everyone else only sees it.
 */
new class extends Component {
    #[Locked]
    public Project $project;

    public string $latitude = '';

    public string $longitude = '';

    public function mount(): void
    {
        $this->fillFromProject();
    }

    public function save(SetProjectMapLocation $setProjectMapLocation): void
    {
        $this->authorize('update', $this->project);

        $setProjectMapLocation->handle($this->project, $this->latitude, $this->longitude);
        $this->fillFromProject();

        Flux::toast(variant: 'success', text: $this->project->hasMapLocation() ? __('Location saved.') : __('Location removed.'));
    }

    public function clear(SetProjectMapLocation $setProjectMapLocation): void
    {
        $this->authorize('update', $this->project);

        $setProjectMapLocation->handle($this->project, null, null);
        $this->fillFromProject();

        Flux::toast(variant: 'success', text: __('Location removed.'));
    }

    /**
     * Where the map opens: the project's point, else its municipality, else
     * the whole country.
     *
     * @return array{center: array{0: float, 1: float}, zoom: int}
     */
    public function initialView(): array
    {
        if ($this->project->hasMapLocation()) {
            return [
                'center' => [(float) $this->project->latitude, (float) $this->project->longitude],
                'zoom' => config()->integer('media.map.municipality_zoom') + 2,
            ];
        }

        $municipality = $this->project->municipality;

        if ($municipality !== null && $municipality->latitude !== null && $municipality->longitude !== null) {
            return [
                'center' => [(float) $municipality->latitude, (float) $municipality->longitude],
                'zoom' => config()->integer('media.map.municipality_zoom'),
            ];
        }

        /** @var array{0: float, 1: float} $center */
        $center = config()->array('media.map.default_center');

        return ['center' => $center, 'zoom' => config()->integer('media.map.default_zoom')];
    }

    private function fillFromProject(): void
    {
        $this->latitude = $this->project->latitude === null ? '' : (string) $this->project->latitude;
        $this->longitude = $this->project->longitude === null ? '' : (string) $this->project->longitude;
    }
}; ?>

<div class="space-y-4" data-test="project-map">
    @php($view = $this->initialView())
    @php($canEdit = auth()->user()?->can('update', $project) ?? false)

    <flux:heading size="lg">{{ __('Location on the map') }}</flux:heading>

    <div
        x-data="mapPicker({
            tileUrl: @js(config('media.map.tile_url')),
            attribution: @js(config('media.map.attribution')),
            maxZoom: {{ config()->integer('media.map.max_zoom') }},
            center: @js($view['center']),
            zoom: {{ $view['zoom'] }},
            editable: @js($canEdit),
        })"
        class="space-y-4"
    >
        <div wire:ignore class="relative z-0 h-80 w-full overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
            <div x-ref="map" class="size-full"></div>
        </div>

        @if ($canEdit)
            <flux:text size="sm">{{ __('Click the map to mark the project, or type the coordinates. Then save.') }}</flux:text>

            <form wire:submit="save" class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="latitude" :label="__('Latitude')" inputmode="decimal" placeholder="4.5709" />
                <flux:input wire:model="longitude" :label="__('Longitude')" inputmode="decimal" placeholder="-74.2973" />

                <div class="flex gap-2 sm:col-span-2">
                    <flux:button type="submit" variant="primary">{{ __('Save location') }}</flux:button>
                    @if ($project->hasMapLocation())
                        <flux:button variant="ghost" wire:click="clear">{{ __('Remove location') }}</flux:button>
                    @endif
                </div>
            </form>
        @elseif (! $project->hasMapLocation())
            <flux:text size="sm">{{ __('The project is not marked on the map yet.') }}</flux:text>
        @endif
    </div>
</div>
