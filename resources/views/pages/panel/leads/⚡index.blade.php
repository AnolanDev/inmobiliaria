<?php

use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Support\Format;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/*
 * Visit requests, newest first. Administrators see all of them and filter
 * by advisor (also the unassigned ones); advisors see only the ones
 * assigned to them. A request whose advisor was deactivated (or is no
 * longer an advisor) keeps its advisor and says so, for an administrator
 * to reassign it.
 */
new class extends Component {
    use WithPagination;

    /** The administrators' filter for requests without an advisor. */
    public const UNASSIGNED = 'sin-asignar';

    #[Url(as: 'estado', except: '')]
    public string $status = '';

    #[Url(as: 'proyecto', except: '')]
    public string $project = '';

    #[Url(as: 'asesor', except: '')]
    public string $advisor = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Lead::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'project', 'advisor'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Lead>
     */
    #[Computed]
    public function leads(): LengthAwarePaginator
    {
        $this->authorize('viewAny', Lead::class);

        return Lead::query()
            ->when(! $this->canSeeAll, fn (Builder $query) => $query->where('assigned_user_id', (int) Auth::id()))
            ->when($this->canSeeAll && $this->advisor === self::UNASSIGNED, fn (Builder $query) => $query->whereNull('assigned_user_id'))
            ->when($this->canSeeAll && ctype_digit($this->advisor), fn (Builder $query) => $query->where('assigned_user_id', (int) $this->advisor))
            ->when(LeadStatus::tryFrom($this->status), fn (Builder $query, LeadStatus $status) => $query->where('status', $status))
            ->when(ctype_digit($this->project), fn (Builder $query) => $query->where('project_id', (int) $this->project))
            ->with(['project:id,name', 'unit:id,code', 'assignedUser:id,name,role,deactivated_at'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);
    }

    /**
     * Administrators see every request; advisors, their own.
     */
    #[Computed]
    public function canSeeAll(): bool
    {
        return Gate::allows('assign', Lead::class);
    }

    /**
     * Advisors with requests, and the active ones (for the administrators' filter).
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function advisors(): Collection
    {
        return User::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('id', Lead::query()->select('assigned_user_id')->whereNotNull('assigned_user_id'))
                ->orWhere(fn (Builder $query) => $query->where('role', Role::Advisor)->whereNull('deactivated_at')))
            ->orderBy('name')
            ->get(['id', 'name', 'deactivated_at']);
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::query()->orderBy('name')->get(['id', 'name']);
    }

    public function render(): View
    {
        return $this->view()->title(__('Visit requests'));
    }
}; ?>

<section class="w-full space-y-6">
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <div>
        <flux:heading size="xl" level="1">{{ __('Visit requests') }}</flux:heading>
        <flux:subheading>{{ $this->canSeeAll ? __('Requests from the website. Each one goes to the first advisor of its project.') : __('The requests from the website assigned to you.') }}</flux:subheading>
    </div>

    <div class="flex flex-wrap gap-4">
        <flux:select wire:model.live="status" class="max-w-48" data-test="status-filter">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (LeadStatus::options() as $value => $label)
                <flux:select.option :value="$value" wire:key="status-{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="project" class="max-w-56" data-test="project-filter">
            <flux:select.option value="">{{ __('All projects') }}</flux:select.option>
            @foreach ($this->projects as $option)
                <flux:select.option :value="(string) $option->id" wire:key="project-{{ $option->id }}">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($this->canSeeAll)
            <flux:select wire:model.live="advisor" class="max-w-56" data-test="advisor-filter">
                <flux:select.option value="">{{ __('All advisors') }}</flux:select.option>
                <flux:select.option :value="$this::UNASSIGNED">{{ __('Unassigned') }}</flux:select.option>
                @foreach ($this->advisors as $option)
                    <flux:select.option :value="(string) $option->id" wire:key="advisor-{{ $option->id }}">
                        {{ $option->name }}{{ $option->isActive() ? '' : ' ('.__('deactivated').')' }}
                    </flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>

    <flux:table :paginate="$this->leads">
        <flux:table.columns>
            <flux:table.column>{{ __('Received') }}</flux:table.column>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Project') }}</flux:table.column>
            <flux:table.column>{{ __('Preference') }}</flux:table.column>
            <flux:table.column>{{ __('Advisor') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->leads as $lead)
                <flux:table.row :key="$lead->id" data-test="lead-row-{{ $lead->id }}">
                    <flux:table.cell>{{ Format::dateTime($lead->created_at) }}</flux:table.cell>
                    <flux:table.cell variant="strong">
                        <flux:link :href="route('leads.show', $lead)" wire:navigate>
                            @can('viewContactData', $lead) {{ $lead->name }} @else {{ __('Request #:id', ['id' => $lead->id]) }} @endcan
                        </flux:link>
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $lead->project->name }}
                        @if ($lead->unit !== null)
                            <flux:text size="sm">{{ __('Unit :code', ['code' => $lead->unit->code]) }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $lead->preference->label() }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($lead->assignedUser === null)
                            <flux:badge size="sm" color="amber">{{ __('Unassigned') }}</flux:badge>
                        @else
                            {{ $lead->assignedUser->name }}
                            @if (! $lead->assignedUser->isActive())
                                <flux:badge size="sm" color="red" data-test="deactivated-advisor-{{ $lead->id }}">{{ __('Deactivated') }}</flux:badge>
                            @elseif ($lead->assignedUser->role !== Role::Advisor)
                                <flux:badge size="sm" color="red" data-test="former-advisor-{{ $lead->id }}">{{ __('No longer an advisor') }}</flux:badge>
                            @endif
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$lead->status->color()">{{ $lead->status->label() }}</flux:badge>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">{{ __('No visit requests.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
