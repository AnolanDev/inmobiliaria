<?php

use App\Actions\Projects\RemoveProjectVideo;
use App\Actions\Projects\RemoveProjectVideoPoster;
use App\Actions\Projects\SetProjectVideoFile;
use App\Actions\Projects\SetProjectVideoLink;
use App\Actions\Projects\SetProjectVideoPoster;
use App\Enums\VideoSource;
use App\Models\Project;
use App\Support\UploadLimit;
use Flux\Flux;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * A project's video: a YouTube or Vimeo link (recommended, it takes no
 * space on the server) or an uploaded .mp4. Nothing is loaded from YouTube
 * or Vimeo until someone clicks play.
 */
new class extends Component {
    use WithFileUploads;

    #[Locked]
    public Project $project;

    /** Which option the form shows: "link" or "upload". */
    public string $mode = 'link';

    public string $videoUrl = '';

    public ?TemporaryUploadedFile $videoFile = null;

    public ?TemporaryUploadedFile $poster = null;

    public function mount(): void
    {
        $this->mode = $this->project->video_source === VideoSource::Upload ? 'upload' : 'link';
        $this->videoUrl = $this->project->videoLink()?->watchUrl() ?? '';
    }

    /**
     * The cover photo is the default poster: follow gallery changes.
     */
    #[On('project-media-changed')]
    public function refreshCover(): void
    {
        $this->project->unsetRelation('cover');
    }

    public function saveLink(SetProjectVideoLink $setProjectVideoLink): void
    {
        $this->authorize('update', $this->project);

        $this->resetValidation('videoUrl');

        try {
            $setProjectVideoLink->handle($this->project, $this->videoUrl);
        } catch (ValidationException $exception) {
            $this->addError('videoUrl', $exception->validator->errors()->first());

            return;
        }

        $this->videoUrl = $this->project->videoLink()?->watchUrl() ?? $this->videoUrl;

        Flux::toast(variant: 'success', text: __('Video saved.'));
    }

    /**
     * Saves the uploaded .mp4. Called by the browser once the file is up.
     *
     * @return array{saved: bool, message: string|null}
     */
    public function saveVideoFile(SetProjectVideoFile $setProjectVideoFile): array
    {
        $this->authorize('update', $this->project);

        $file = $this->videoFile;
        $this->videoFile = null;

        $result = $this->store($file, fn (UploadedFile $file) => $setProjectVideoFile->handle($this->project, $file));

        if ($result['saved']) {
            $this->mode = 'upload';
            Flux::toast(variant: 'success', text: __('Video saved.'));
        }

        return $result;
    }

    /**
     * @return array{saved: bool, message: string|null}
     */
    public function savePoster(SetProjectVideoPoster $setProjectVideoPoster): array
    {
        $this->authorize('update', $this->project);

        $file = $this->poster;
        $this->poster = null;

        return $this->store($file, fn (UploadedFile $file) => $setProjectVideoPoster->handle($this->project, $file));
    }

    public function removePoster(RemoveProjectVideoPoster $removeProjectVideoPoster): void
    {
        $this->authorize('update', $this->project);

        $removeProjectVideoPoster->handle($this->project);
        Flux::toast(variant: 'success', text: __('Poster removed. The cover photo is shown instead.'));
    }

    public function removeVideo(RemoveProjectVideo $removeProjectVideo): void
    {
        $this->authorize('update', $this->project);

        $removeProjectVideo->handle($this->project);
        $this->videoUrl = '';

        Flux::toast(variant: 'success', text: __('Video removed.'));
    }

    public function maxVideoKilobytes(): int
    {
        return app(UploadLimit::class)->kilobytes(config()->integer('media.video.max_kilobytes'));
    }

    public function maxPosterKilobytes(): int
    {
        return app(UploadLimit::class)->kilobytes(config()->integer('media.photos.max_kilobytes'));
    }

    /**
     * Runs the action on the uploaded file, then discards the temporary file.
     *
     * @param  \Closure(UploadedFile): void  $save
     * @return array{saved: bool, message: string|null}
     */
    private function store(?TemporaryUploadedFile $file, \Closure $save): array
    {
        if ($file === null) {
            return ['saved' => false, 'message' => __('The file could not be uploaded. Try again.')];
        }

        try {
            $save($file);
        } catch (ValidationException $exception) {
            return ['saved' => false, 'message' => $exception->validator->errors()->first()];
        } finally {
            $file->delete();
        }

        return ['saved' => true, 'message' => null];
    }
}; ?>

<div class="space-y-4" data-test="project-video">
    @php
        $link = $project->videoLink();
        $videoUrl = $project->videoUrl();
        $posterUrl = $project->videoPosterUrl();
        $maxVideoKilobytes = $this->maxVideoKilobytes();
        $maxPosterKilobytes = $this->maxPosterKilobytes();
    @endphp

    <flux:heading size="lg">{{ __('Video') }}</flux:heading>

    @if ($link !== null)
        {{-- The provider's player is created only after a click: no request to YouTube or Vimeo before. --}}
        <div x-data="{ playing: false, embedUrl: @js($link->embedUrl()) }" class="aspect-video w-full max-w-xl overflow-hidden rounded-lg bg-zinc-900" data-test="video-link-preview">
            <button
                type="button"
                x-show="! playing"
                x-on:click="playing = true"
                class="relative flex size-full items-center justify-center"
                aria-label="{{ __('Play video') }}"
            >
                @if ($posterUrl)
                    <img src="{{ $posterUrl }}" alt="" class="absolute inset-0 size-full object-cover opacity-80" />
                @endif
                <flux:icon.play-circle variant="solid" class="relative size-16 text-white" />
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
        <flux:text size="sm">
            <flux:link :href="$link->watchUrl()" target="_blank" rel="noopener noreferrer">{{ $link->watchUrl() }}</flux:link>
        </flux:text>
    @elseif ($videoUrl !== null)
        <video
            src="{{ $videoUrl }}"
            @if ($posterUrl) poster="{{ $posterUrl }}" @endif
            controls
            preload="none"
            class="aspect-video w-full max-w-xl rounded-lg bg-zinc-900"
            data-test="video-file-preview"
        ></video>
    @else
        <flux:text>{{ __('This project has no video.') }}</flux:text>
    @endif

    @can('update', $project)
        <flux:radio.group wire:model.live="mode" :label="__('How to add the video')" variant="segmented" class="max-w-md">
            <flux:radio value="link" :label="__('YouTube or Vimeo link (recommended)')" />
            <flux:radio value="upload" :label="__('.mp4 file')" />
        </flux:radio.group>

        @if ($mode === 'link')
            <form wire:submit="saveLink" class="max-w-xl space-y-3">
                <flux:input
                    wire:model="videoUrl"
                    type="url"
                    :label="__('Video link')"
                    :description="__('Upload the video to YouTube or Vimeo and paste its link here. It takes no space on the server and plays better on phones.')"
                    placeholder="https://www.youtube.com/watch?v=…"
                    required
                />
                <flux:button type="submit" variant="primary">{{ __('Save link') }}</flux:button>
            </form>
        @else
            <div
                x-data="sequentialUpload({
                    property: 'videoFile',
                    action: 'saveVideoFile',
                    maxBytes: {{ $maxVideoKilobytes * 1024 }},
                    messages: {
                        progress: @js(__(':saved of :total ready')),
                        tooLarge: @js(__('The video weighs more than :max. Compress it (for example with HandBrake, "Fast 720p30") or use a YouTube or Vimeo link.', ['max' => UploadLimit::label($maxVideoKilobytes)])),
                        uploadFailed: @js(__('The file could not be uploaded. Try again.')),
                    },
                })"
                class="max-w-xl space-y-3"
            >
                <flux:text size="sm">
                    {{ __('Only .mp4, up to :max. A YouTube or Vimeo link is better: it takes no space on the server.', ['max' => UploadLimit::label($maxVideoKilobytes)]) }}
                </flux:text>
                <div class="flex items-center gap-3">
                    <flux:button icon="film" x-on:click="$refs.input.click()" x-bind:disabled="busy">{{ __('Choose .mp4 video') }}</flux:button>
                    <input type="file" x-ref="input" class="hidden" accept="video/mp4,.mp4" x-on:change="upload($event.target.files)" />
                    <flux:text size="sm" x-show="busy" x-cloak x-text="percent + ' %'"></flux:text>
                </div>
                <template x-for="failure in failures" :key="failure.name">
                    <flux:text size="sm" class="text-red-600 dark:text-red-400" x-text="failure.message"></flux:text>
                </template>
            </div>
        @endif

        @if ($link !== null || $videoUrl !== null)
            <div class="max-w-xl space-y-3">
                <flux:heading>{{ __('Poster') }}</flux:heading>
                <flux:text size="sm">
                    @if ($project->video_poster_path !== null)
                        {{ __('The video shows its own poster before it plays.') }}
                    @else
                        {{ __('Before it plays, the video shows the cover photo. You can choose another image.') }}
                    @endif
                </flux:text>

                <div
                    x-data="sequentialUpload({
                        property: 'poster',
                        action: 'savePoster',
                        maxBytes: {{ $maxPosterKilobytes * 1024 }},
                        messages: {
                            progress: @js(__(':saved of :total ready')),
                            tooLarge: @js(__('The photo weighs more than :max.', ['max' => UploadLimit::label($maxPosterKilobytes)])),
                            uploadFailed: @js(__('The file could not be uploaded. Try again.')),
                        },
                    })"
                    class="space-y-2"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button size="sm" icon="photo" x-on:click="$refs.input.click()" x-bind:disabled="busy">{{ __('Choose poster') }}</flux:button>
                        <input type="file" x-ref="input" class="hidden" accept="image/jpeg,image/png,image/webp" x-on:change="upload($event.target.files)" />
                        @if ($project->video_poster_path !== null)
                            <flux:button size="sm" variant="ghost" wire:click="removePoster">{{ __('Use the cover photo') }}</flux:button>
                        @endif
                        <flux:text size="sm" x-show="busy" x-cloak x-text="percent + ' %'"></flux:text>
                    </div>
                    <template x-for="failure in failures" :key="failure.name">
                        <flux:text size="sm" class="text-red-600 dark:text-red-400" x-text="failure.message"></flux:text>
                    </template>
                </div>
            </div>

            <flux:button
                variant="danger"
                size="sm"
                icon="trash"
                wire:click="removeVideo"
                wire:confirm="{{ __('Remove the video from this project?') }}"
            >{{ __('Remove video') }}</flux:button>
        @endif
    @endcan
</div>
