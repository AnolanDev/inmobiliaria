<?php

namespace App\Actions\Leads;

use App\Models\Lead;
use App\Models\User;
use App\Support\HistoryNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a visit request and its history (cascade), when the owner of the
 * data asks (administrators only: the caller checks LeadPolicy::delete).
 * The log keeps who deleted which request and why, never the visitor's
 * data.
 */
class DeleteLead
{
    /**
     * @throws ValidationException on "note"
     */
    public function handle(User $by, Lead $lead, string $note): void
    {
        $note = HistoryNote::validated($note);

        DB::transaction(function () use ($lead): void {
            Lead::query()->lockForUpdate()->findOrFail($lead->id)->delete();
        });

        Log::info('Visit request deleted from the panel', ['lead_id' => $lead->id, 'user_id' => $by->id, 'note' => $note]);
    }
}
