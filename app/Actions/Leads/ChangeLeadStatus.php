<?php

namespace App\Actions\Leads;

use App\Enums\LeadEventType;
use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\User;
use App\Support\HistoryNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Changes a visit request's status, with a note in its history. The caller
 * checks LeadPolicy::update.
 */
class ChangeLeadStatus
{
    /**
     * @throws ValidationException on "status" or "note"
     */
    public function handle(User $by, Lead $lead, string $status, string $note): void
    {
        Validator::make(['status' => $status], ['status' => ['required', Rule::enum(LeadStatus::class)]])->validate();
        $note = HistoryNote::validated($note);
        $newStatus = LeadStatus::from($status);

        DB::transaction(function () use ($by, $lead, $newStatus, $note): void {
            $locked = Lead::query()->lockForUpdate()->findOrFail($lead->id);

            if ($locked->status === $newStatus) {
                throw ValidationException::withMessages(['status' => __('The request already has that status.')]);
            }

            $locked->forceFill(['status' => $newStatus, 'last_activity_at' => now()])->save();
            LeadEvent::record($locked, LeadEventType::StatusChanged, $by, $note, $newStatus);
        });

        $lead->refresh();
    }
}
