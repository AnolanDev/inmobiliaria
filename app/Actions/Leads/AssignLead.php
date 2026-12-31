<?php

namespace App\Actions\Leads;

use App\Enums\LeadEventType;
use App\Enums\Role;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns a visit request to an active advisor (administrators only: the
 * caller checks LeadPolicy::assign). The new advisor gets an e-mail.
 */
class AssignLead
{
    public function __construct(private NotifyAboutLead $notifyAboutLead) {}

    /**
     * @throws ValidationException on "advisor"
     */
    public function handle(User $by, Lead $lead, int $advisorId): void
    {
        $advisor = User::query()->whereKey($advisorId)->where('role', Role::Advisor)->whereNull('deactivated_at')->first();

        if ($advisor === null) {
            throw ValidationException::withMessages(['advisor' => __('Choose an active advisor.')]);
        }

        DB::transaction(function () use ($by, $lead, $advisor): void {
            $locked = Lead::query()->lockForUpdate()->findOrFail($lead->id);

            if ($locked->assigned_user_id === $advisor->id) {
                throw ValidationException::withMessages(['advisor' => __('The request is already assigned to :name.', ['name' => $advisor->name])]);
            }

            $locked->forceFill(['assigned_user_id' => $advisor->id, 'last_activity_at' => now()])->save();
            LeadEvent::record($locked, LeadEventType::Assigned, $by, assignedUserId: $advisor->id);
        });

        $lead->refresh();
        $this->notifyAboutLead->assigned($lead);
    }
}
