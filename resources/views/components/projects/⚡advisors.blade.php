<?php

use App\Actions\Projects\SetProjectAdvisors;
use App\Models\Advisor;
use App\Models\Project;
use App\Support\ColombianPhone;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * Who attends a project. Administrators and editors choose the advisors;
 * everyone else only sees them. The public site will show only the public
 * ones (Advisor::forPublicSite).
 */
new class extends Component {
    #[Locked]
    public Project $project;

    /** @var list<string> */
    public array $advisorIds = [];

    public function mount(): void
    {
        $this->advisorIds = $this->project->advisors()->pluck('advisors.id')->map(fn (int $id): string => (string) $id)->all();
    }

    public function save(SetProjectAdvisors $setProjectAdvisors): void
    {
        $this->authorize('update', $this->project);

        $setProjectAdvisors->handle($this->project, $this->advisorIds);
        $this->project->unsetRelation('advisors');

        Flux::modal('project-advisors')->close();
        Flux::toast(variant: 'success', text: __('Advisors saved.'));
    }

    /**
     * @return Collection<int, Advisor>
     */
    #[Computed]
    public function allAdvisors(): Collection
    {
        return Advisor::query()->orderBy('sort_order')->orderBy('name')->get();
    }
}; ?>

<div class="space-y-4" data-test="project-advisors">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:heading size="lg">{{ __('Advisors') }}</flux:heading>

        @can('update', $project)
            <flux:modal.trigger name="project-advisors">
                <flux:button size="sm" icon="user-group">{{ __('Choose advisors') }}</flux:button>
            </flux:modal.trigger>
        @endcan
    </div>

    @php($assigned = $project->advisors)

    @if ($assigned->isEmpty())
        <flux:text>{{ __('No advisors attend this project yet.') }}</flux:text>
    @else
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($assigned as $advisor)
                <li wire:key="assigned-{{ $advisor->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <flux:heading>{{ $advisor->name }}</flux:heading>
                        <flux:text size="sm">
                            {{ collect([$advisor->phone ? ColombianPhone::format($advisor->phone) : null, $advisor->email])->filter()->implode(' · ') }}
                        </flux:text>
                    </div>
                    @if ($advisor->is_public)
                        <flux:badge size="sm" color="green">{{ __('Public') }}</flux:badge>
                    @else
                        <flux:badge size="sm" color="zinc">{{ __('Not public') }}</flux:badge>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @can('update', $project)
        <flux:modal name="project-advisors" class="md:w-96">
            <form wire:submit="save" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Advisors of :name', ['name' => $project->name]) }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Only public advisors will appear on the public site.') }}</flux:text>
                </div>

                @if ($this->allAdvisors->isEmpty())
                    <flux:text>
                        {{ __('There are no advisor profiles yet.') }}
                        <flux:link :href="route('advisors.create')" wire:navigate>{{ __('Create one') }}</flux:link>
                    </flux:text>
                @else
                    <flux:checkbox.group wire:model="advisorIds">
                        @foreach ($this->allAdvisors as $advisor)
                            <flux:checkbox
                                :value="(string) $advisor->id"
                                :label="$advisor->name"
                                :description="$advisor->is_public ? null : __('Not public')"
                                wire:key="choice-{{ $advisor->id }}"
                            />
                        @endforeach
                    </flux:checkbox.group>
                @endif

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
