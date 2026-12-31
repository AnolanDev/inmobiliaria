<?php

namespace App\Actions\Leads;

use App\Enums\LeadEventType;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\User;
use App\Support\HistoryNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a note to a visit request's history ("Called, no answer"). The
 * caller checks LeadPolicy::update.
 */
class AddLeadNote
{
    /**
     * @throws ValidationException on "note"
     */
    public function handle(User $by, Lead $lead, string $note): void
    {
        $note = HistoryNote::validated($note);

        DB::transaction(function () use ($by, $lead, $note): void {
            $locked = Lead::query()->lockForUpdate()->findOrFail($lead->id);
            $locked->forceFill(['last_activity_at' => now()])->save();
            LeadEvent::record($locked, LeadEventType::NoteAdded, $by, $note);
        });

        $lead->refresh();
    }
}
