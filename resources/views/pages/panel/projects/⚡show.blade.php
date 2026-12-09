<?php

use App\Actions\Projects\PublishProject;
use App\Actions\Projects\UnpublishProject;
use App\Actions\Units\ApplyReferencePriceToUnits;
use App\Models\Project;
use App\Support\Format;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/*
 * A project's details. Every role may view; administrators and editors may
 * publish and unpublish. Projects are never deleted, only unpublished.
 * Every role sees the reference value per m² and the sale terms;
 * administrators see the internal rules and may apply the reference value
 * to the available units, after a preview.
 */
new class extends Component {
    public Project $project;

    /** The preview of the bulk action is only computed while its modal is open. */
    public bool $previewingReferencePrice = false;

    /** The reference value shown in the preview: applying refuses another one. */
    public ?int $previewedReference = null;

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

    public function previewReferencePrice(): void
    {
        $this->authorize('manageInternalRules', Project::class);

        $this->previewingReferencePrice = true;
        $this->previewedReference = $this->project->reference_price_per_m2;
        Flux::modal('apply-reference-price')->show();
    }

    public function applyReferencePrice(ApplyReferencePriceToUnits $applyReferencePrice): void
    {
        $this->authorize('manageInternalRules', Project::class);

        try {
            if ($this->previewedReference === null) {
                throw ValidationException::withMessages(['project' => __('The project has no reference value per m².')]);
            }

            $changed = $applyReferencePrice->handle($this->project, $this->previewedReference, Auth::user() ?? abort(403));
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->validator->errors()->first());

            return;
        }

        $this->previewingReferencePrice = false;
        unset($this->referencePricePreview);
        Flux::modal('apply-reference-price')->close();
        Flux::toast(variant: 'success', text: trans_choice('{0} No unit changed.|{1} One unit changed its price.|[2,*] :count units changed their price.', $changed));
    }

    /**
     * @return array{count: int, total_before: int, total_after: int, sample: list<array{code: string, before: int, after: int}>}|null
     */
    #[Computed]
    public function referencePricePreview(): ?array
    {
        return $this->previewingReferencePrice
            ? app(ApplyReferencePriceToUnits::class)->preview($this->project)
            : null;
    }

    /**
     * @return array{available: int, reserved: int, blocked: int, sold: int}
     */
    #[Computed]
    public function unitCounts(): array
    {
        return $this->project->unitCounts();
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

    <div class="space-y-4" data-test="sale-terms">
        <flux:heading size="lg">{{ __('Price and sale terms') }}</flux:heading>

        <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
            <div>
                <dt><flux:text size="sm">{{ __('Reference value per m²') }}</flux:text></dt>
                <dd>
                    <flux:heading data-test="reference-price">{{ $project->reference_price_per_m2 === null ? '—' : Format::money($project->reference_price_per_m2) }}</flux:heading>
                    @can('manageInternalRules', \App\Models\Project::class)
                        @if ($project->reference_price_per_m2 !== null)
                            <flux:button size="sm" variant="subtle" class="mt-1" wire:click="previewReferencePrice" data-test="apply-reference-price-button">
                                {{ __('Apply the new value to the available units') }}
                            </flux:button>
                        @endif
                    @endcan
                </dd>
            </div>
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

    @can('manageInternalRules', \App\Models\Project::class)
        <flux:separator />

        <div class="space-y-4" data-test="internal-rules">
            <flux:heading size="lg">{{ __('Internal rules (administrators only)') }}</flux:heading>

            <dl>
                <dt><flux:text size="sm">{{ __('Reservation validity (days)') }}</flux:text></dt>
                <dd>
                    <flux:heading>{{ $project->reservation_days }}</flux:heading>
                    <flux:text size="sm" class="mt-1">{{ __('Days the lot stays reserved. When they run out, it becomes available again.') }}</flux:text>
                </dd>
            </dl>
        </div>

        <flux:modal name="apply-reference-price" class="md:w-[32rem]" wire:close="$set('previewingReferencePrice', false)">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Apply the new value to the available units') }}</flux:heading>
                    <flux:text class="mt-2">
                        {{ __('Only available units that use the reference value change. Sold, blocked and custom-value units keep their price. Each change stays in the history.') }}
                    </flux:text>
                </div>

                @if ($this->referencePricePreview !== null)
                    @php($preview = $this->referencePricePreview)
                    <div data-test="reference-price-preview">
                        @if ($preview['count'] === 0)
                            <flux:text>{{ __('No unit would change: every available unit already uses :value.', ['value' => Format::money((int) $project->reference_price_per_m2)]) }}</flux:text>
                        @else
                            <flux:heading>{{ trans_choice('{1} One unit changes its price.|[2,*] :count units change their price.', $preview['count']) }}</flux:heading>
                            <flux:text class="mt-1">{{ __('Sum of prices: :before → :after', ['before' => Format::money($preview['total_before']), 'after' => Format::money($preview['total_after'])]) }}</flux:text>

                            <ul class="mt-3 space-y-1 text-sm">
                                @foreach ($preview['sample'] as $item)
                                    <li wire:key="sample-{{ $item['code'] }}">{{ $item['code'] }}: {{ Format::money($item['before']) }} → {{ Format::money($item['after']) }}</li>
                                @endforeach
                                @if ($preview['count'] > count($preview['sample']))
                                    <li>{{ __('… and :count more.', ['count' => $preview['count'] - count($preview['sample'])]) }}</li>
                                @endif
                            </ul>
                        @endif
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    @if (($this->referencePricePreview['count'] ?? 0) > 0)
                        <flux:button variant="primary" wire:click="applyReferencePrice" data-test="confirm-apply-reference-price-button">{{ __('Apply') }}</flux:button>
                    @endif
                </div>
            </div>
        </flux:modal>
    @endcan

    <flux:separator />

    <div class="flex flex-wrap items-center justify-between gap-4" data-test="project-units">
        <div>
            <flux:heading size="lg">{{ __('Units') }}</flux:heading>
            <flux:text class="mt-1">
                {{ __(':available available · :reserved reserved · :blocked blocked · :sold sold', $this->unitCounts) }}
            </flux:text>
        </div>
        <flux:button icon="squares-2x2" :href="route('units.index', $project)" wire:navigate data-test="project-units-button">{{ __('See units') }}</flux:button>
    </div>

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

    <div class="space-y-4" data-test="project-listing-details">
        <flux:heading size="lg">{{ __('Summary, services and travel times') }}</flux:heading>

        <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <dt><flux:text size="sm">{{ __('Summary') }}</flux:text></dt>
                <dd><flux:text class="text-zinc-800 dark:text-white">{{ $project->summary ?? '—' }}</flux:text></dd>
            </div>
            <div>
                <dt><flux:text size="sm">{{ __('Services') }}</flux:text></dt>
                <dd>
                    @forelse ($project->services as $service)
                        <flux:text class="text-zinc-800 dark:text-white" wire:key="service-{{ $service->id }}">{{ $service->service->label() }}@if ($service->detail) · {{ $service->detail }}@endif</flux:text>
                    @empty
                        <flux:text>—</flux:text>
                    @endforelse
                </dd>
            </div>
            <div>
                <dt><flux:text size="sm">{{ __('Travel times') }}</flux:text></dt>
                <dd>
                    @forelse ($project->travelTimes as $travelTime)
                        <flux:text class="text-zinc-800 dark:text-white" wire:key="travel-time-{{ $travelTime->id }}">{{ $travelTime->place }} · {{ Format::duration($travelTime->minutes) }}</flux:text>
                    @empty
                        <flux:text>—</flux:text>
                    @endforelse
                </dd>
            </div>
        </dl>
    </div>

    <flux:separator />

    <div class="space-y-4" data-test="project-legal-details">
        <div>
            <flux:heading size="lg">{{ __('Legal certainty') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Shown on the public site. Only administrators change it.') }}</flux:text>
        </div>

        <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
            <div>
                <dt><flux:text size="sm">{{ __('Deed type') }}</flux:text></dt>
                <dd><flux:heading>{{ $project->deedLabel() ?? '—' }}</flux:heading></dd>
            </div>
            <div>
                <dt><flux:text size="sm">{{ __('Subdivision license') }}</flux:text></dt>
                <dd>
                    <flux:heading>
                        {{ $project->subdivision_license_number ?? '—' }}
                        @if ($project->subdivision_license_date)
                            · {{ Format::calendarDate($project->subdivision_license_date) }}
                        @endif
                    </flux:heading>
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt><flux:text size="sm">{{ __('The price includes') }}</flux:text></dt>
                <dd>
                    @forelse ($project->priceInclusions as $inclusion)
                        <flux:text class="text-zinc-800 dark:text-white" wire:key="inclusion-{{ $inclusion->id }}">{{ $inclusion->label }}</flux:text>
                    @empty
                        <flux:text>—</flux:text>
                    @endforelse
                </dd>
            </div>
        </dl>
    </div>

    <flux:separator />

    <livewire:projects.advisors :$project />

    <flux:separator />

    <livewire:projects.amenities :$project />

    <flux:separator />

    <livewire:projects.gallery :$project />

    <flux:separator />

    <livewire:projects.video :$project />

    <flux:separator />

    <livewire:projects.documents :$project />

    <flux:separator />

    <livewire:projects.map-location :$project />
</section>
