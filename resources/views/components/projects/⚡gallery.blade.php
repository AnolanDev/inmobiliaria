<?php

use App\Actions\Projects\AddProjectPhoto;
use App\Actions\Projects\DeleteProjectPhoto;
use App\Actions\Projects\MoveProjectPhoto;
use App\Actions\Projects\SetProjectCover;
use App\Models\Project;
use App\Models\ProjectMedia;
use App\Support\UploadLimit;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * A project's photo gallery. Every role sees it; administrators and editors
 * upload, order, choose the cover and delete. Photos are uploaded and saved
 * one at a time, so a photo that fails never takes the rest with it.
 */
new class extends Component {
    use WithFileUploads;

    #[Locked]
    public Project $project;

    public ?TemporaryUploadedFile $photo = null;

    #[Locked]
    public ?int $editingPhotoId = null;

    public string $alt = '';

    /**
     * Saves the uploaded photo. Called once per file by the browser.
     *
     * @return array{saved: bool, message: string|null}
     */
    public function savePhoto(AddProjectPhoto $addProjectPhoto): array
    {
        $this->authorize('update', $this->project);

        $photo = $this->photo;
        $this->photo = null;

        if ($photo === null) {
            return ['saved' => false, 'message' => __('The photo could not be uploaded. Try again.')];
        }

        try {
            $addProjectPhoto->handle($this->project, $photo);
        } catch (ValidationException $exception) {
            return ['saved' => false, 'message' => $exception->validator->errors()->first()];
        } finally {
            $photo->delete();
        }

        $this->dispatch('project-media-changed');

        return ['saved' => true, 'message' => null];
    }

    public function setCover(int $photoId, SetProjectCover $setProjectCover): void
    {
        $this->authorize('update', $this->project);

        $setProjectCover->handle($this->findPhoto($photoId));
        $this->dispatch('project-media-changed');
    }

    /**
     * Called by wire:sort with the photo and its new zero-based position.
     */
    public function movePhoto(int $photoId, int $position, MoveProjectPhoto $moveProjectPhoto): void
    {
        $this->authorize('update', $this->project);

        $moveProjectPhoto->handle($this->findPhoto($photoId), $position);
    }

    public function editAlt(int $photoId): void
    {
        $this->authorize('update', $this->project);

        $photo = $this->findPhoto($photoId);
        $this->editingPhotoId = $photo->id;
        $this->alt = $photo->alt;
        $this->resetValidation();

        Flux::modal('photo-alt')->show();
    }

    public function saveAlt(): void
    {
        $this->authorize('update', $this->project);

        $validated = $this->validate(['alt' => ['required', 'string', 'max:255']]);

        if ($this->editingPhotoId === null) {
            return;
        }

        $this->findPhoto($this->editingPhotoId)->forceFill(['alt' => $validated['alt']])->save();
        $this->editingPhotoId = null;

        Flux::modal('photo-alt')->close();
        Flux::toast(variant: 'success', text: __('Description saved.'));
    }

    public function deletePhoto(int $photoId, DeleteProjectPhoto $deleteProjectPhoto): void
    {
        $this->authorize('update', $this->project);

        try {
            $deleteProjectPhoto->handle($this->findPhoto($photoId));
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->validator->errors()->first());

            return;
        }

        $this->dispatch('project-media-changed');
        Flux::toast(variant: 'success', text: __('Photo deleted.'));
    }

    /**
     * The largest photo the server takes, in kilobytes.
     */
    public function maxKilobytes(): int
    {
        return app(UploadLimit::class)->kilobytes(config()->integer('media.photos.max_kilobytes'));
    }

    private function findPhoto(int $photoId): ProjectMedia
    {
        return $this->project->photos()->findOrFail($photoId);
    }
}; ?>

<div class="space-y-4" data-test="project-gallery">
    @php
        $photos = $project->photos()->get();
        $maxPhotos = config()->integer('media.photos.max_per_project');
        $maxKilobytes = $this->maxKilobytes();
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:heading size="lg">{{ __('Photos') }}</flux:heading>
        <flux:text size="sm">{{ __(':count of :max photos', ['count' => $photos->count(), 'max' => $maxPhotos]) }}</flux:text>
    </div>

    @can('update', $project)
        <div
            x-data="sequentialUpload({
                property: 'photo',
                action: 'savePhoto',
                maxBytes: {{ $maxKilobytes * 1024 }},
                messages: {
                    progress: @js(__(':saved of :total ready')),
                    tooLarge: @js(__('The photo weighs more than :max.', ['max' => UploadLimit::label($maxKilobytes)])),
                    uploadFailed: @js(__('The photo could not be uploaded. Try again.')),
                },
            })"
            class="space-y-3"
        >
            <div class="flex flex-wrap items-center gap-3">
                <flux:button icon="photo" x-on:click="$refs.input.click()" x-bind:disabled="busy">
                    {{ __('Add photos') }}
                </flux:button>
                <input
                    type="file"
                    x-ref="input"
                    class="hidden"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    x-on:change="upload($event.target.files)"
                    data-test="photo-input"
                />
                <flux:text size="sm">
                    {{ __('JPG, PNG or WebP, up to :max each. They are saved one by one, without location data.', ['max' => UploadLimit::label($maxKilobytes)]) }}
                </flux:text>
            </div>

            <div x-show="total > 0" x-cloak class="space-y-2">
                <div class="flex items-center gap-3">
                    <flux:text size="sm" class="font-medium" x-text="progressText()"></flux:text>
                    <flux:text size="sm" x-show="busy" x-text="percent + ' %'"></flux:text>
                </div>

                <template x-if="failures.length > 0">
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="__('These photos were not saved:')">
                        <flux:callout.text>
                            <ul class="list-disc ps-5">
                                <template x-for="failure in failures" :key="failure.name">
                                    <li><span class="font-medium" x-text="failure.name"></span>: <span x-text="failure.message"></span></li>
                                </template>
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                </template>
            </div>
        </div>
    @endcan

    @if ($photos->isEmpty())
        <flux:text>{{ __('No photos yet. The first photo becomes the cover.') }}</flux:text>
    @else
        <ul
            class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4"
            @can('update', $project) wire:sort="movePhoto" @endcan
        >
            @foreach ($photos as $item)
                <li
                    wire:key="photo-{{ $item->id }}"
                    wire:sort:item="{{ $item->id }}"
                    class="group relative overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700"
                    data-test="photo-{{ $item->id }}"
                >
                    <img
                        src="{{ $item->thumbUrl() }}"
                        alt="{{ $item->alt }}"
                        width="{{ config()->integer('media.photos.thumb_width') }}"
                        loading="lazy"
                        class="aspect-[4/3] w-full object-cover"
                    />

                    @if ($item->is_cover)
                        <flux:badge size="sm" color="zinc" variant="solid" class="absolute start-2 top-2">{{ __('Cover') }}</flux:badge>
                    @endif

                    @can('update', $project)
                        <div class="absolute end-2 top-2" wire:sort:ignore>
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('Photo options')" />

                                <flux:menu>
                                    @unless ($item->is_cover)
                                        <flux:menu.item icon="star" wire:click="setCover({{ $item->id }})">{{ __('Use as cover') }}</flux:menu.item>
                                    @endunless
                                    <flux:menu.item icon="pencil-square" wire:click="editAlt({{ $item->id }})">{{ __('Edit description') }}</flux:menu.item>
                                    <flux:menu.item
                                        icon="trash"
                                        variant="danger"
                                        wire:click="deletePhoto({{ $item->id }})"
                                        wire:confirm="{{ __('Delete this photo? This cannot be undone.') }}"
                                    >{{ __('Delete') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                    @endcan
                </li>
            @endforeach
        </ul>

        @can('update', $project)
            <flux:text size="sm">{{ __('Drag the photos to change their order.') }}</flux:text>
        @endcan
    @endif

    @can('update', $project)
        <flux:modal name="photo-alt" class="md:w-96">
            <form wire:submit="saveAlt" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Photo description') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('What the photo shows, for visitors who cannot see it.') }}</flux:text>
                </div>

                <flux:input wire:model="alt" :label="__('Description')" required maxlength="255" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
