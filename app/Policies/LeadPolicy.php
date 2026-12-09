<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Lead;
use App\Models\User;

/**
 * Visit requests carry the visitor's personal data (Ley 1581): only
 * administrators and the advisor assigned to each request see it. Advisors
 * see only their own requests; editors none. Only administrators assign
 * and delete (when the owner of the data asks, or as the retention does).
 */
class LeadPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Advisor], true);
    }

    public function view(User $user, Lead $lead): bool
    {
        return $this->assignedOrAdministers($user, $lead);
    }

    /**
     * The visitor's name, phone, e-mail and message, and the history's notes.
     */
    public function viewContactData(User $user, Lead $lead): bool
    {
        return $this->assignedOrAdministers($user, $lead);
    }

    /**
     * Change the status or add a note.
     */
    public function update(User $user, Lead $lead): bool
    {
        return $this->assignedOrAdministers($user, $lead);
    }

    public function assign(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    public function delete(User $user, Lead $lead): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * Administrators, or the assigned advisor while they are still an advisor.
     */
    private function assignedOrAdministers(User $user, Lead $lead): bool
    {
        return $user->role === Role::Admin
            || ($user->role === Role::Advisor && $lead->assigned_user_id === $user->id);
    }
}
