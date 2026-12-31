<?php

use App\Enums\ReservationStatus;
use App\Models\Project;
use App\Models\Reservation;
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
 * Every reservation, newest first. Advisors and administrators see which
 * units are reserved, by whom and until when; the client's name only on
 * their own reservations (administrators: all). The detail is only for the
 * owner and administrators. A reservation whose deadline passed shows as
 * expired even before the scheduled expiry marks it.
 */
new class extends Component {
    use WithPagination;

    /** Status filter values: "current" and "expired" are calculated, not stored. */
    public const CURRENT = 'current';

    public const EXPIRED = 'expired';

    /** The advisors' filter for their own reservations. */
    public const MINE = 'mine';

    #[Url(as: 'estado', except: '')]
    public string $status = '';

    #[Url(as: 'asesor', except: '')]
    public string $owner = '';

    #[Url(as: 'proyecto', except: '')]
    public string $project = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Reservation::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'owner', 'project'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Reservation>
     */
    #[Computed]
    public function reservations(): LengthAwarePaginator
    {
        $ownerId = match (true) {
            $this->owner === self::MINE => (int) Auth::id(),
            $this->canFilterByAdvisor && ctype_digit($this->owner) => (int) $this->owner,
            default => null,
        };

        // Only the columns the list shows. The client's name is read only where
        // the person may see it: every row for administrators, their own for advisors.
        $columns = ['reservations.id', 'reservations.unit_id', 'reservations.user_id', 'reservations.reserved_at', 'reservations.expires_at', 'reservations.status'];

        return Reservation::query()
            ->select($columns)
            ->when(
                $this->canFilterByAdvisor,
                fn (Builder $query) => $query->addSelect('reservations.client_name'),
                fn (Builder $query) => $query->selectRaw('IF(reservations.user_id = ?, reservations.client_name, NULL) AS client_name', [(int) Auth::id()]),
            )
            ->when($this->status === self::CURRENT, fn (Builder $query) => $query->current())
            ->when($this->status === self::EXPIRED, fn (Builder $query) => $query->pastDeadline())
            ->when(in_array($this->status, [ReservationStatus::Released->value, ReservationStatus::Converted->value], true), fn (Builder $query) => $query->where('status', $this->status))
            ->when($ownerId !== null, fn (Builder $query) => $query->where('user_id', $ownerId))
            ->when(ctype_digit($this->project), fn (Builder $query) => $query->whereHas('unit', fn (Builder $unit) => $unit->where('project_id', (int) $this->project)))
            ->with(['unit.project', 'user'])
            ->orderByDesc('reserved_at')
            ->orderByDesc('id')
            ->paginate(25);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function statusOptions(): array
    {
        return [
            self::CURRENT => ReservationStatus::Active->label(),
            self::EXPIRED => ReservationStatus::Expired->label(),
            ReservationStatus::Released->value => ReservationStatus::Released->label(),
            ReservationStatus::Converted->value => ReservationStatus::Converted->label(),
        ];
    }

    /**
     * Administrators filter by any owner; advisors only by "mine".
     */
    #[Computed]
    public function canFilterByAdvisor(): bool
    {
        return Gate::allows('reserveForAnother', Reservation::class);
    }

    /**
     * Users who own at least one reservation (for the administrators' filter).
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function owners(): Collection
    {
        return User::query()
            ->whereIn('id', Reservation::query()->select('user_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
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
        return $this->view()->title(__('Reservations'));
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Reservations') }}</flux:heading>
        <flux:subheading>{{ __('Deadlines in Bogotá time. A reservation ends at the end of its last day.') }}</flux:subheading>
    </div>

    <div class="flex flex-wrap gap-4">
        <flux:select wire:model.live="status" class="max-w-48" data-test="status-filter">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach ($this->statusOptions as $value => $label)
                <flux:select.option :value="$value" wire:key="status-{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="owner" class="max-w-56" data-test="owner-filter">
            <flux:select.option value="">{{ __('All advisors') }}</flux:select.option>
            <flux:select.option :value="$this::MINE">{{ __('Mine') }}</flux:select.option>
            @if ($this->canFilterByAdvisor)
                @foreach ($this->owners as $owner)
                    <flux:select.option :value="(string) $owner->id" wire:key="owner-{{ $owner->id }}">{{ $owner->name }}</flux:select.option>
                @endforeach
            @endif
        </flux:select>

        <flux:select wire:model.live="project" class="max-w-56" data-test="project-filter">
            <flux:select.option value="">{{ __('All projects') }}</flux:select.option>
            @foreach ($this->projects as $project)
                <flux:select.option :value="(string) $project->id" wire:key="project-{{ $project->id }}">{{ $project->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->reservations">
        <flux:table.columns>
            <flux:table.column>{{ __('Unit') }}</flux:table.column>
            <flux:table.column>{{ __('Project') }}</flux:table.column>
            <flux:table.column>{{ __('Advisor') }}</flux:table.column>
            <flux:table.column>{{ __('Client') }}</flux:table.column>
            <flux:table.column>{{ __('Reserved on') }}</flux:table.column>
            <flux:table.column>{{ __('Deadline') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->reservations as $reservation)
                @php($status = $reservation->displayStatus())
                <flux:table.row :key="$reservation->id" data-test="reservation-row-{{ $reservation->id }}">
                    <flux:table.cell variant="strong">
                        @can('view', $reservation)
                            <flux:link :href="route('reservations.show', $reservation)" wire:navigate>{{ $reservation->unit->code }}</flux:link>
                        @else
                            <flux:link :href="route('units.show', $reservation->unit)" wire:navigate>{{ $reservation->unit->code }}</flux:link>
                        @endcan
                    </flux:table.cell>
                    <flux:table.cell>{{ $reservation->unit->project->name }}</flux:table.cell>
                    <flux:table.cell>{{ $reservation->user->name }}</flux:table.cell>
                    <flux:table.cell>
                        @can('viewClientData', $reservation)
                            {{ $reservation->client_name }}
                        @else
                            <span class="text-zinc-400">—</span>
                        @endcan
                    </flux:table.cell>
                    <flux:table.cell>{{ Format::date($reservation->reserved_at) }}</flux:table.cell>
                    <flux:table.cell>
                        {{ Format::date($reservation->expires_at) }}
                        @if ($status === \App\Enums\ReservationStatus::Active)
                            @php($daysLeft = $reservation->daysLeft())
                            <flux:text size="sm" data-test="days-left-{{ $reservation->id }}">
                                {{ match ($daysLeft) {
                                    0 => __('Ends today'),
                                    1 => __('Ends tomorrow'),
                                    default => __(':count days left', ['count' => $daysLeft]),
                                } }}
                            </flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$status->color()" data-test="reservation-status-{{ $reservation->id }}">{{ $status->label() }}</flux:badge>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7">{{ __('No reservations.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
