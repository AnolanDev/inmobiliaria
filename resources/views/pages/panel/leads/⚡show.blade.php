<?php

use App\Actions\Leads\AddLeadNote;
use App\Actions\Leads\AssignLead;
use App\Actions\Leads\ChangeLeadStatus;
use App\Actions\Leads\DeleteLead;
use App\Enums\LeadEventType;
use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Models\Lead;
use App\Models\User;
use App\Support\ColombianPhone;
use App\Support\Format;
use App\Support\WhatsAppLink;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
 * A visit request: the visitor's contact details (WhatsApp and phone
 * links), what they asked for, the policy version they accepted and the
 * history, newest first. Only the assigned advisor and administrators open
 * it. Both change the status (with a note) and add notes; administrators
 * also assign it to an active advisor and delete it when the owner of the
 * data asks.
 */
new class extends Component {
    public Lead $lead;

    public string $newStatus = '';

    public string $note = '';

    public string $advisorId = '';

    public function mount(Lead $lead): void
    {
        $this->authorize('view', $lead);
        $this->lead = $lead;
    }

    public function startAction(string $action): void
    {
        $this->authorize('update', $this->lead);

        $this->reset('note', 'newStatus', 'advisorId');
        $this->resetErrorBag();
        Flux::modal($action)->show();
    }

    public function changeStatus(ChangeLeadStatus $changeLeadStatus): void
    {
        $this->authorize('update', $this->lead);

        $changeLeadStatus->handle($this->actor(), $this->lead, $this->newStatus, $this->note);
        $this->afterChange('change-status', __('Status changed.'));
    }

    public function addNote(AddLeadNote $addLeadNote): void
    {
        $this->authorize('update', $this->lead);

        $addLeadNote->handle($this->actor(), $this->lead, $this->note);
        $this->afterChange('add-note', __('Note added.'));
    }

    public function assign(AssignLead $assignLead): void
    {
        $this->authorize('assign', Lead::class);

        $assignLead->handle($this->actor(), $this->lead, (int) $this->advisorId);
        $this->afterChange('assign', __('Request assigned. The advisor gets an e-mail.'));
    }

    public function delete(DeleteLead $deleteLead): void
    {
        $this->authorize('delete', $this->lead);

        $deleteLead->handle($this->actor(), $this->lead, $this->note);
        session()->flash('status', __('Visit request deleted, with its history.'));
        $this->redirectRoute('leads.index', navigate: true);
    }

    /**
     * Active advisors, for the assignment.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function activeAdvisors(): Collection
    {
        return User::query()->where('role', Role::Advisor)->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name']);
    }

    public function render(): View
    {
        // Every request, not only the actions: a request reassigned while
        // this page is open stops showing its data to the former advisor.
        $this->authorize('view', $this->lead);

        $this->lead->loadMissing(['project:id,name,slug', 'unit:id,code', 'assignedUser:id,name,role,deactivated_at', 'privacyPolicy:id,version,published_at', 'events.user:id,name', 'events.assignedUser:id,name']);

        return $this->view()->title(__('Visit request'));
    }

    private function afterChange(string $modal, string $message): void
    {
        $this->reset('note', 'newStatus', 'advisorId');
        $this->lead->unsetRelation('events');
        $this->lead->unsetRelation('assignedUser');
        Flux::modal($modal)->close();
        Flux::toast(variant: 'success', text: $message);
    }

    private function actor(): User
    {
        return Auth::user() ?? abort(403);
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-2">
            <flux:heading size="xl" level="1">{{ $lead->name }}</flux:heading>
            <div class="flex flex-wrap items-center gap-2">
                <flux:badge size="sm" :color="$lead->status->color()" data-test="lead-status">{{ $lead->status->label() }}</flux:badge>
                <flux:text size="sm">{{ __('Received on :date', ['date' => Format::dateTime($lead->created_at)]) }}</flux:text>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" wire:click="startAction('change-status')" data-test="change-status-button">{{ __('Change status') }}</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="startAction('add-note')" data-test="add-note-button">{{ __('Add note') }}</flux:button>
            @can('assign', Lead::class)
                <flux:button size="sm" variant="ghost" wire:click="startAction('assign')" data-test="assign-button">{{ __('Assign') }}</flux:button>
            @endcan
            @can('delete', $lead)
                <flux:button size="sm" variant="danger" wire:click="startAction('delete')" data-test="delete-lead-button">{{ __('Delete') }}</flux:button>
            @endcan
        </div>
    </div>

    <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2" data-test="lead-contact">
        <div>
            <dt><flux:text size="sm">{{ __('Mobile') }}</flux:text></dt>
            <dd class="flex flex-wrap items-center gap-3">
                <flux:heading>{{ ColombianPhone::format($lead->phone) }}</flux:heading>
                <flux:link :href="WhatsAppLink::to($lead->phone, __('Hello :name, I am writing about your visit request to :project.', ['name' => $lead->name, 'project' => $lead->project->name]))" target="_blank" rel="noopener noreferrer">WhatsApp</flux:link>
                <flux:link :href="'tel:'.$lead->phone">{{ __('Call') }}</flux:link>
            </dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('E-mail') }}</flux:text></dt>
            <dd>
                @if ($lead->email !== null)
                    <flux:link :href="'mailto:'.$lead->email">{{ $lead->email }}</flux:link>
                @else
                    <flux:heading>—</flux:heading>
                @endif
            </dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Project') }}</flux:text></dt>
            <dd>
                <flux:heading>
                    {{ $lead->project->name }}
                    @if ($lead->unit !== null)
                        · {{ __('Unit :code', ['code' => $lead->unit->code]) }}
                    @endif
                </flux:heading>
            </dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Preference') }}</flux:text></dt>
            <dd><flux:heading>{{ $lead->preference->label() }}</flux:heading></dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Advisor') }}</flux:text></dt>
            <dd>
                @if ($lead->assignedUser === null)
                    <flux:badge size="sm" color="amber">{{ __('Unassigned') }}</flux:badge>
                @else
                    <flux:heading>
                        {{ $lead->assignedUser->name }}
                        @if (! $lead->assignedUser->isActive())
                            <flux:badge size="sm" color="red">{{ __('Deactivated') }}</flux:badge>
                        @elseif ($lead->assignedUser->role !== Role::Advisor)
                            <flux:badge size="sm" color="red">{{ __('No longer an advisor') }}</flux:badge>
                        @endif
                    </flux:heading>
                @endif
            </dd>
        </div>
        <div>
            <dt><flux:text size="sm">{{ __('Privacy policy accepted') }}</flux:text></dt>
            <dd><flux:heading>{{ __('Version :version, on :date', ['version' => $lead->privacyPolicy->version, 'date' => Format::dateTime($lead->privacy_accepted_at)]) }}</flux:heading></dd>
        </div>
        @if ($lead->message !== null)
            <div class="sm:col-span-2">
                <dt><flux:text size="sm">{{ __('Message') }}</flux:text></dt>
                <dd><flux:text class="whitespace-pre-line text-zinc-800 dark:text-white">{{ $lead->message }}</flux:text></dd>
            </div>
        @endif
    </dl>

    <flux:separator />

    <div class="space-y-4" data-test="lead-history">
        <flux:heading size="lg">{{ __('History') }}</flux:heading>
        <ul class="space-y-3">
            @foreach ($lead->events as $event)
                <li wire:key="event-{{ $event->id }}" class="rounded-lg border border-zinc-200 px-4 py-3 dark:border-zinc-700">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading>
                            @if ($event->event === LeadEventType::StatusChanged && $event->status !== null)
                                {{ __('Status: :status', ['status' => $event->status->label()]) }}
                            @elseif ($event->event === LeadEventType::Assigned)
                                {{ __('Assigned to :name', ['name' => $event->assignedUser->name ?? '—']) }}
                            @else
                                {{ $event->event->label() }}
                            @endif
                        </flux:heading>
                        <flux:text size="sm">{{ Format::dateTime($event->occurred_at) }} · {{ $event->user->name ?? __('Website') }}</flux:text>
                    </div>
                    @if ($event->note !== null)
                        <flux:text class="mt-1 whitespace-pre-line">{{ $event->note }}</flux:text>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>

    <flux:modal name="change-status" class="md:w-96">
        <form wire:submit="changeStatus" class="space-y-6">
            <flux:heading size="lg">{{ __('Change status') }}</flux:heading>
            <flux:select wire:model="newStatus" :label="__('New status')" :placeholder="__('Choose a status')">
                @foreach (LeadStatus::options() as $value => $label)
                    <flux:select.option :value="$value" wire:key="new-status-{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:textarea wire:model="note" :label="__('Note')" :description:trailing="__('Required. It stays in the history.')" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="confirm-change-status">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="add-note" class="md:w-96">
        <form wire:submit="addNote" class="space-y-6">
            <flux:heading size="lg">{{ __('Add note') }}</flux:heading>
            <flux:textarea wire:model="note" :label="__('Note')" :description:trailing="__('It stays in the history.')" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @can('assign', Lead::class)
        <flux:modal name="assign" class="md:w-96">
            <form wire:submit="assign" class="space-y-6">
                <flux:heading size="lg">{{ __('Assign to an advisor') }}</flux:heading>
                <flux:select wire:model="advisorId" name="advisor" :label="__('Advisor')" :placeholder="__('Choose an advisor')">
                    @foreach ($this->activeAdvisors as $option)
                        <flux:select.option :value="(string) $option->id" wire:key="assign-{{ $option->id }}">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="advisor" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Assign') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan

    @can('delete', $lead)
        <flux:modal name="delete" class="md:w-96">
            <form wire:submit="delete" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Delete this request?') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('The request and its history are deleted and cannot be recovered. Do it when the owner of the data asks for it.') }}</flux:text>
                </div>
                <flux:textarea wire:model="note" :label="__('Reason')" :description:trailing="__('Required. It stays in the application log, without the visitor’s data.')" rows="3" required />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger" data-test="confirm-delete-lead">{{ __('Delete') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</section>
