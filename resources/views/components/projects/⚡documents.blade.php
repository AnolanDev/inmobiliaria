<?php

use App\Actions\Projects\RemoveProjectBrochure;
use App\Actions\Projects\RemoveProjectMasterplan;
use App\Actions\Projects\SetProjectBrochure;
use App\Actions\Projects\SetProjectMasterplan;
use App\Models\Project;
use App\Support\UploadLimit;
use Flux\Flux;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * A project's brochure (a PDF the site offers as a download) and its
 * masterplan (an image the site lets visitors enlarge). Administrators and
 * editors upload and remove them, one file per request.
 */
new class extends Component {
    use WithFileUploads;

    #[Locked]
    public Project $project;

    public ?TemporaryUploadedFile $brochure = null;

    public ?TemporaryUploadedFile $masterplan = null;

    /**
     * Saves the uploaded PDF. Called by the browser once the file is up.
     *
     * @return array{saved: bool, message: string|null}
     */
    public function saveBrochure(SetProjectBrochure $setProjectBrochure): array
    {
        $this->authorize('update', $this->project);

        $file = $this->brochure;
        $this->brochure = null;

        $result = $this->store($file, fn (UploadedFile $file) => $setProjectBrochure->handle($this->project, $file));

        if ($result['saved']) {
            Flux::toast(variant: 'success', text: __('Brochure saved.'));
        }

        return $result;
    }

    public function removeBrochure(RemoveProjectBrochure $removeProjectBrochure): void
    {
        $this->authorize('update', $this->project);

        $removeProjectBrochure->handle($this->project);
        Flux::toast(variant: 'success', text: __('Brochure removed.'));
    }

    /**
     * @return array{saved: bool, message: string|null}
     */
    public function saveMasterplan(SetProjectMasterplan $setProjectMasterplan): array
    {
        $this->authorize('update', $this->project);

        $file = $this->masterplan;
        $this->masterplan = null;

        $result = $this->store($file, fn (UploadedFile $file) => $setProjectMasterplan->handle($this->project, $file));

        if ($result['saved']) {
            Flux::toast(variant: 'success', text: __('Masterplan saved.'));
        }

        return $result;
    }

    public function removeMasterplan(RemoveProjectMasterplan $removeProjectMasterplan): void
    {
        $this->authorize('update', $this->project);

        $removeProjectMasterplan->handle($this->project);
        Flux::toast(variant: 'success', text: __('Masterplan removed.'));
    }

    public function maxBrochureKilobytes(): int
    {
        return app(UploadLimit::class)->kilobytes(config()->integer('media.brochure.max_kilobytes'));
    }

    public function maxImageKilobytes(): int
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

<div class="space-y-8" data-test="project-documents">
    @php
        $maxBrochureKilobytes = $this->maxBrochureKilobytes();
        $maxImageKilobytes = $this->maxImageKilobytes();
        $uploadMessages = [
            'progress' => __(':saved of :total ready'),
            'uploadFailed' => __('The file could not be uploaded. Try again.'),
        ];
    @endphp

    <div class="space-y-3" data-test="project-brochure">
        <flux:heading size="lg">{{ __('Brochure') }}</flux:heading>

        @if ($project->hasBrochure())
            <flux:text>{{ __('PDF of :size. The site offers it as a download.', ['size' => UploadLimit::label((int) $project->brochure_kilobytes)]) }}</flux:text>
        @else
            <flux:text>{{ __('This project has no brochure.') }}</flux:text>
        @endif

        @can('update', $project)
            <div
                x-data="sequentialUpload({ property: 'brochure', action: 'saveBrochure', maxBytes: {{ $maxBrochureKilobytes * 1024 }}, messages: @js([...$uploadMessages, 'tooLarge' => __('The brochure weighs more than :max.', ['max' => UploadLimit::label($maxBrochureKilobytes)])]) })"
                class="space-y-2"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" icon="document-arrow-up" x-on:click="$refs.input.click()" x-bind:disabled="busy">
                        {{ $project->hasBrochure() ? __('Change brochure') : __('Add brochure') }}
                    </flux:button>
                    <input type="file" x-ref="input" class="hidden" accept="application/pdf,.pdf" x-on:change="upload($event.target.files)" />
                    @if ($project->hasBrochure())
                        <flux:button
                            size="sm"
                            variant="ghost"
                            wire:click="removeBrochure"
                            wire:confirm="{{ __('Remove the brochure?') }}"
                            data-test="remove-brochure-button"
                        >{{ __('Remove brochure') }}</flux:button>
                    @endif
                    <flux:text size="sm" x-show="busy" x-cloak x-text="percent + ' %'"></flux:text>
                </div>
                <flux:text size="sm">{{ __('Only PDF, up to :max.', ['max' => UploadLimit::label($maxBrochureKilobytes)]) }}</flux:text>
                <template x-for="failure in failures" :key="failure.name">
                    <flux:text size="sm" class="text-red-600 dark:text-red-400" x-text="failure.message"></flux:text>
                </template>
            </div>
        @endcan
    </div>

    <div class="space-y-3" data-test="project-masterplan">
        <flux:heading size="lg">{{ __('Masterplan') }}</flux:heading>

        @if ($project->masterplanThumbUrl() !== null)
            <a href="{{ $project->masterplanUrl() }}" target="_blank" rel="noopener" class="block max-w-md">
                <img src="{{ $project->masterplanThumbUrl() }}" alt="{{ __('Masterplan of :name', ['name' => $project->name]) }}" class="w-full rounded-lg border border-zinc-200 dark:border-zinc-700" loading="lazy" />
            </a>
        @else
            <flux:text>{{ __('This project has no masterplan.') }}</flux:text>
        @endif

        @can('update', $project)
            <div
                x-data="sequentialUpload({ property: 'masterplan', action: 'saveMasterplan', maxBytes: {{ $maxImageKilobytes * 1024 }}, messages: @js([...$uploadMessages, 'tooLarge' => __('The image weighs more than :max.', ['max' => UploadLimit::label($maxImageKilobytes)])]) })"
                class="space-y-2"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" icon="map" x-on:click="$refs.input.click()" x-bind:disabled="busy">
                        {{ $project->masterplan_path === null ? __('Add masterplan') : __('Change masterplan') }}
                    </flux:button>
                    <input type="file" x-ref="input" class="hidden" accept="image/jpeg,image/png,image/webp" x-on:change="upload($event.target.files)" />
                    @if ($project->masterplan_path !== null)
                        <flux:button
                            size="sm"
                            variant="ghost"
                            wire:click="removeMasterplan"
                            wire:confirm="{{ __('Remove the masterplan?') }}"
                            data-test="remove-masterplan-button"
                        >{{ __('Remove masterplan') }}</flux:button>
                    @endif
                    <flux:text size="sm" x-show="busy" x-cloak x-text="percent + ' %'"></flux:text>
                </div>
                <flux:text size="sm">{{ __('JPEG, PNG or WebP, up to :max. It is kept large so its details read when enlarged.', ['max' => UploadLimit::label($maxImageKilobytes)]) }}</flux:text>
                <template x-for="failure in failures" :key="failure.name">
                    <flux:text size="sm" class="text-red-600 dark:text-red-400" x-text="failure.message"></flux:text>
                </template>
            </div>
        @endcan
    </div>
</div>
