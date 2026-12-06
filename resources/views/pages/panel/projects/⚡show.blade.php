<?php

use App\Actions\Projects\PublishProject;
use App\Actions\Projects\UnpublishProject;
use App\Models\Project;
use App\Support\Format;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/*
 * A project's details. Every role may view; administrators and editors may
 * publish and unpublish. Projects are never deleted, only unpublished.
 */
new class extends Component {
    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    public function publish(PublishProject $publishProject): void
    {
        $this->authorize('publish', $this->project);

        try {
            $publishProject->handle($this->project);
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->validator->errors()->first());

            return;
        }

        Flux::toast(variant: 'success', text: __('Project published.'));
    }

    public function unpublish(UnpublishProject $unpublishProject): void
    {
        $this->authorize('publish', $this->project);

        $unpublishProject->handle($this->project);
        Flux::toast(variant: 'success', text: __('Project unpublished.'));
    }

    /**
     * Photos changed in the gallery: re-render, so the list of what is
     * missing before publishing stays current.
     */
    #[On('project-media-changed')]
    public function refreshMedia(): void
    {
        $this->project->unsetRelation('cover');
    }

    public function render(): View
    {
        return $this->view()->title($this->project->name);
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-2">
            <flux:heading size="xl" level="1">{{ $project->name }}</flux:heading>
            <div class="flex items-center gap-2">
                @if ($project->isPublished())
                    <flux:badge size="sm" color="green">{{ __('Published') }}</flux:badge>
                    <flux:text size="sm">{{ __('Since :date', ['date' => Format::dateTime($project->published_at)]) }}</flux:text>
                @else
                    <flux:badge size="sm" color="zinc">{{ __('Draft') }}</flux:badge>
                @endif
            </div>
        </div>

        <div class="flex gap-2">
            @can('update', $project)
                <flux:button icon="pencil-square" :href="route('projects.edit', $project)" wire:navigate data-test="edit-project-button">
                    {{ __('Edit') }}
                </flux:button>
            @endcan
            @can('publish', $project)
                @if ($project->isPublished())
                    <flux:button
                        icon="eye-slash"
                        wire:click="unpublish"
                        wire:confirm="{{ __('Unpublish :name? It will no longer appear on the public site.', ['name' => $project->name]) }}"
                        data-test="unpublish-project-button"
                    >{{ __('Unpublish') }}</flux:button>
                @else
                    <flux:button variant="primary" icon="globe-alt" wire:click="publish" data-test="publish-project-button">
                        {{ __('Publish') }}
                    </flux:button>
                @endif
            @endcan
        </div>
    </div>

    @if (! $project->isPublished() && $project->missingForPublication() !== [])
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('Not ready to publish')">
            <flux:callout.text>
                {{ __('To publish, complete: :fields.', ['fields' => implode(', ', $project->missingForPublication())]) }}
            </flux:callout.text>
        </flux:callout>
    @endif

    <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
        <div>
            <dt><flux:text size="sm">{{ __('Location') }}</flux:text></dt>
            <dd>
                <flux:heading>
                    @if ($project->municipality)
                        {{ $project->municipality->name }}, {{ $project->municipality->department->name }}
                    @else
                        {{ __('No location') }}
                    @endif
                </flux:heading>
            </dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Zone') }}</flux:text></dt>
            <dd><flux:heading>{{ $project->zone?->label() ?? '—' }}</flux:heading></dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Address on the public site') }}</flux:text></dt>
            <dd><flux:heading>/{{ $project->slug }}</flux:heading></dd>
        </div>
    </dl>

    <flux:separator />

    <div class="space-y-4">
        <flux:heading size="lg">{{ __('Financing terms') }}</flux:heading>

        <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
            <div>
                <dt><flux:text size="sm">{{ __('Reservation amount') }}</flux:text></dt>
                <dd><flux:heading>{{ $project->reservation_amount === null ? '—' : Format::money($project->reservation_amount) }}</flux:heading></dd>
            </div>
            <div>
                <dt><flux:text size="sm">{{ __('Down payment (%)') }}</flux:text></dt>
                <dd><flux:heading>{{ $project->down_payment_percent === null ? '—' : $project->down_payment_percent.' %' }}</flux:heading></dd>
            </div>
            <div>
                <dt><flux:text size="sm">{{ __('Number of down payment installments') }}</flux:text></dt>
                <dd><flux:heading>{{ $project->down_payment_installments ?? '—' }}</flux:heading></dd>
            </div>
            <div>
                <dt><flux:text size="sm">{{ __('Number of balance installments') }}</flux:text></dt>
                <dd><flux:heading>{{ $project->balance_installments ?? '—' }}</flux:heading></dd>
            </div>
        </dl>
    </div>

    @can('manageReservationRules', \App\Models\Project::class)
        <flux:separator />

        <div class="space-y-4" data-test="reservation-rules">
            <flux:heading size="lg">{{ __('Reservation rules (internal use)') }}</flux:heading>

            <dl>
                <dt><flux:text size="sm">{{ __('Reservation validity (days)') }}</flux:text></dt>
                <dd>
                    <flux:heading>{{ $project->reservation_days }}</flux:heading>
                    <flux:text size="sm" class="mt-1">{{ __('Days the lot stays reserved. When they run out, it becomes available again.') }}</flux:text>
                </dd>
            </dl>
        </div>
    @endcan

    <flux:separator />

    <div class="space-y-4">
        <flux:heading size="lg">{{ __('Description') }}</flux:heading>

        @if (filled($project->description))
            <div
                class="space-y-3 text-sm text-zinc-700 dark:text-zinc-300 [&_a]:underline [&_h1]:font-semibold [&_h2]:font-semibold [&_h3]:font-semibold [&_ol]:list-decimal [&_ol]:ps-6 [&_strong]:font-semibold [&_ul]:list-disc [&_ul]:ps-6"
                data-test="project-description"
            >
                {!! $project->descriptionHtml() !!}
            </div>
        @else
            <flux:text>{{ __('No description yet.') }}</flux:text>
        @endif
    </div>

    <flux:separator />

    <livewire:projects.advisors :$project />

    <flux:separator />

    <livewire:projects.gallery :$project />

    <flux:separator />

    <livewire:projects.video :$project />

    <flux:separator />

    <livewire:projects.map-location :$project />
</section>
