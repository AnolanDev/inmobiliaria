<?php

use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\DeactivateUser;
use App\Actions\Users\InviteUser;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\SendUserInvitation;
use App\Enums\Role;
use App\Models\User;
use App\Support\Format;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/*
 * Users (administrators only): invite, change role, deactivate, reactivate
 * and re-send invitations. Every action authorizes on its own: Livewire
 * requests do not go through the route's "can" middleware again.
 */
new #[Title('Users')] class extends Component {
    use WithPagination;

    public string $name = '';

    public string $email = '';

    public string $role = 'advisor';

    #[Locked]
    public ?int $editingUserId = null;

    public string $newRole = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function invite(InviteUser $inviteUser): void
    {
        $this->authorize('invite', User::class);

        $user = $inviteUser->handle([
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
        ]);

        $this->reset('name', 'email', 'role');
        Flux::modal('invite-user')->close();
        Flux::toast(variant: 'success', text: __('Invitation sent to :email.', ['email' => $user->email]));
    }

    public function editRole(int $userId): void
    {
        $user = $this->findUser($userId);
        $this->authorize('changeRole', $user);

        $this->editingUserId = $user->id;
        $this->newRole = $user->role->value;
        $this->resetErrorBag();
        Flux::modal('change-role')->show();
    }

    public function saveRole(ChangeUserRole $changeUserRole): void
    {
        $user = $this->findUser((int) $this->editingUserId);
        $this->authorize('changeRole', $user);

        $this->validate(['newRole' => ['required', Rule::enum(Role::class)]]);

        $this->runAction(fn () => $changeUserRole->handle($user, Role::from($this->newRole)), __('Role updated.'));
        Flux::modal('change-role')->close();
    }

    public function deactivate(int $userId, DeactivateUser $deactivateUser): void
    {
        $user = $this->findUser($userId);
        $this->authorize('deactivate', $user);

        $this->runAction(fn () => $deactivateUser->handle($user), __('User deactivated.'));
    }

    public function reactivate(int $userId, ReactivateUser $reactivateUser): void
    {
        $user = $this->findUser($userId);
        $this->authorize('reactivate', $user);

        $reactivateUser->handle($user);
        Flux::toast(variant: 'success', text: __('User reactivated.'));
    }

    public function resendInvitation(int $userId, SendUserInvitation $sendInvitation): void
    {
        $user = $this->findUser($userId);
        $this->authorize('resendInvitation', $user);

        $this->runAction(fn () => $sendInvitation->handle($user), __('Invitation sent to :email.', ['email' => $user->email]));
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()->orderBy('name')->paginate(20);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function roles(): array
    {
        return Role::options();
    }

    private function findUser(int $userId): User
    {
        return User::query()->findOrFail($userId);
    }

    /**
     * Business rule failures (such as removing the last administrator) are
     * shown as a toast, not as a field error.
     */
    private function runAction(\Closure $action, string $success): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->validator->errors()->first());

            return;
        }

        Flux::toast(variant: 'success', text: $success);
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Users') }}</flux:heading>
            <flux:subheading>{{ __('Invite people to the panel and manage their roles.') }}</flux:subheading>
        </div>

        <flux:modal.trigger name="invite-user">
            <flux:button variant="primary" icon="user-plus" data-test="invite-user-button">{{ __('Invite user') }}</flux:button>
        </flux:modal.trigger>
    </div>

    <flux:table :paginate="$this->users">
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Email') }}</flux:table.column>
            <flux:table.column>{{ __('Role') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('Created') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($this->users as $user)
                <flux:table.row :key="$user->id">
                    <flux:table.cell variant="strong">{{ $user->name }}</flux:table.cell>
                    <flux:table.cell>{{ $user->email }}</flux:table.cell>
                    <flux:table.cell>{{ $user->role->label() }}</flux:table.cell>
                    <flux:table.cell>
                        @if (! $user->isActive())
                            <flux:badge size="sm" color="zinc">{{ __('Deactivated') }}</flux:badge>
                        @elseif ($user->hasPendingInvitation())
                            <flux:badge size="sm" color="amber">{{ __('Invitation pending') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="green">{{ __('Active') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ Format::dateTime($user->created_at) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @if (auth()->user()->is($user))
                            <flux:text size="sm">{{ __('You') }}</flux:text>
                        @else
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions')" />

                                <flux:menu>
                                    @can('changeRole', $user)
                                        <flux:menu.item icon="identification" wire:click="editRole({{ $user->id }})">{{ __('Change role') }}</flux:menu.item>
                                    @endcan
                                    @can('resendInvitation', $user)
                                        <flux:menu.item icon="envelope" wire:click="resendInvitation({{ $user->id }})">{{ __('Resend invitation') }}</flux:menu.item>
                                    @endcan
                                    @can('deactivate', $user)
                                        <flux:menu.item
                                            icon="no-symbol"
                                            variant="danger"
                                            wire:click="deactivate({{ $user->id }})"
                                            wire:confirm="{{ __('Deactivate :name? They will be logged out and will not be able to log in.', ['name' => $user->name]) }}"
                                        >{{ __('Deactivate') }}</flux:menu.item>
                                    @endcan
                                    @can('reactivate', $user)
                                        <flux:menu.item icon="arrow-path" wire:click="reactivate({{ $user->id }})">{{ __('Reactivate') }}</flux:menu.item>
                                    @endcan
                                </flux:menu>
                            </flux:dropdown>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal name="invite-user" class="md:w-96">
        <form wire:submit="invite" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Invite user') }}</flux:heading>
                <flux:text class="mt-2">{{ __('They will receive an e-mail with a link to set their password.') }}</flux:text>
            </div>

            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:input wire:model="email" :label="__('Email')" type="email" required />
            <flux:select wire:model="role" :label="__('Role')">
                @foreach ($this->roles as $value => $label)
                    <flux:select.option :value="$value" wire:key="invite-role-{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Send invitation') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="change-role" class="md:w-96">
        <form wire:submit="saveRole" class="space-y-6">
            <flux:heading size="lg">{{ __('Change role') }}</flux:heading>

            <flux:select wire:model="newRole" :label="__('Role')">
                @foreach ($this->roles as $value => $label)
                    <flux:select.option :value="$value" wire:key="new-role-{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
