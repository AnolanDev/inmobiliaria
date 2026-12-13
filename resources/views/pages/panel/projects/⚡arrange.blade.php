<?php

use App\Actions\Projects\MoveProject;
use App\Actions\Projects\SetProjectFeatured;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * "Orden en el sitio" (administrators only): every project, drafts too, in
 * the manual order of the public site (home page and catalog), moved by
 * dragging or with "Subir" and "Bajar" (both with MoveProject); and the
 * "Destacado" mark of the home page cover, at most Project::MAX_FEATURED
 * (SetProjectFeatured). A featured draft takes a slot but never shows on
 * the site. Every drop, click or check saves at once, and checks the
 * administrator again.
 */
new #[Title('Order on the site')] class extends Component
{
    /**
     * The "Destacado" checkboxes, as stored: project id => featured.
     *
     * @var array<int, bool>
     */
    public array $featured = [];

    /** The last move, for screen readers. */
    public string $announcement = '';

    public function mount(): void
    {
        $this->authorize('arrange', Project::class);

        $this->syncFeatured();
    }

    /**
     * Called by wire:sort with the project and its new zero-based position.
     */
    public function move(int $projectId, int $position, MoveProject $moveProject): void
    {
        $project = $this->arrangeable($projectId);

        $moveProject->handle($project, $position);
        $this->announceMove($project);
    }

    public function moveUp(int $projectId, MoveProject $moveProject): void
    {
        $project = $this->arrangeable($projectId);

        $moveProject->step($project, -1);
        $this->announceMove($project);
        $this->keepFocus($project, 'up', 'down');
    }

    public function moveDown(int $projectId, MoveProject $moveProject): void
    {
        $project = $this->arrangeable($projectId);

        $moveProject->step($project, 1);
        $this->announceMove($project);
        $this->keepFocus($project, 'down', 'up');
    }

    /**
     * A "Destacado" checkbox changed. On a refusal (no free slot), the
     * checkboxes go back to what is stored.
     */
    public function updatedFeatured(mixed $value, int|string $projectId): void
    {
        $project = $this->arrangeable((int) $projectId);

        try {
            app(SetProjectFeatured::class)->handle($project, (bool) $value);
        } finally {
            unset($this->projects);
            $this->syncFeatured();
        }
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::query()->inSiteOrder()->get(['id', 'name', 'published_at', 'sort_order', 'featured_slot']);
    }

    private function arrangeable(int $projectId): Project
    {
        $this->authorize('arrange', Project::class);

        return Project::query()->findOrFail($projectId);
    }

    private function syncFeatured(): void
    {
        $this->featured = $this->projects->mapWithKeys(fn (Project $project): array => [$project->id => $project->featured_slot !== null])->all();
    }

    private function announceMove(Project $project): void
    {
        unset($this->projects);
        $position = $this->projects->search(fn (Project $listed): bool => $listed->id === $project->id);

        $this->announcement = __(':name: position :position of :total.', [
            'name' => $project->name,
            'position' => $position === false ? '' : $position + 1,
            'total' => $this->projects->count(),
        ]);
    }

    /**
     * After the list is drawn again, the focus goes back to the moved row:
     * to the same button, or to the other one when that is gone (the first
     * row has no "up", the last no "down").
     */
    private function keepFocus(Project $project, string $button, string $otherButton): void
    {
        $this->js("setTimeout(() => (document.getElementById('move-{$button}-{$project->id}') ?? document.getElementById('move-{$otherButton}-{$project->id}'))?.focus())");
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Order on the site') }}</flux:heading>
        <flux:subheading>{{ __('The order of the projects on the home page and in the catalog, and the featured ones that rotate on the cover. Drag a project or use its buttons: every change is saved at once.') }}</flux:subheading>
    </div>

    <flux:text data-test="featured-count">{{ __(':count of :max featured', ['count' => count(array_filter($featured)), 'max' => Project::MAX_FEATURED]) }}</flux:text>

    @error('featured')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" data-test="featured-error" />
    @enderror

    <p class="sr-only" aria-live="polite" data-test="arrange-announcement">{{ $announcement }}</p>

    <ol class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" wire:sort="move" data-test="arrange-list">
        @forelse ($this->projects as $project)
            <li wire:key="arrange-{{ $project->id }}" wire:sort:item="{{ $project->id }}" class="flex flex-wrap items-center gap-3 px-4 py-3" data-test="arrange-row">
                <flux:icon icon="bars-2" variant="micro" class="cursor-grab text-zinc-400" />

                <div class="min-w-0 flex-1">
                    <flux:heading>{{ $project->name }}</flux:heading>
                    @if ($project->published_at === null && $project->featured_slot !== null)
                        <flux:text size="sm" data-test="featured-draft-{{ $project->id }}">{{ __('Draft: not shown on the site.') }}</flux:text>
                    @endif
                </div>

                @if ($project->published_at !== null)
                    <flux:badge size="sm" color="green">{{ __('Published') }}</flux:badge>
                @else
                    <flux:badge size="sm" color="zinc">{{ __('Draft') }}</flux:badge>
                @endif

                <div class="flex items-center gap-1" wire:sort:ignore>
                    <flux:checkbox
                        wire:model.live="featured.{{ $project->id }}"
                        :label="__('Featured')"
                        :aria-label="__('Featured: :name', ['name' => $project->name])"
                        data-test="featured-{{ $project->id }}"
                    />

                    @unless ($loop->first)
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="chevron-up"
                            id="move-up-{{ $project->id }}"
                            wire:click="moveUp({{ $project->id }})"
                            :aria-label="__('Move :name up', ['name' => $project->name])"
                            data-test="move-up-{{ $project->id }}"
                        />
                    @endunless
                    @unless ($loop->last)
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="chevron-down"
                            id="move-down-{{ $project->id }}"
                            wire:click="moveDown({{ $project->id }})"
                            :aria-label="__('Move :name down', ['name' => $project->name])"
                            data-test="move-down-{{ $project->id }}"
                        />
                    @endunless
                </div>
            </li>
        @empty
            <li class="px-4 py-3"><flux:text>{{ __('No projects yet.') }}</flux:text></li>
        @endforelse
    </ol>
</section>
