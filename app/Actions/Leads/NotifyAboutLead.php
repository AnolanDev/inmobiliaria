<?php

namespace App\Actions\Leads;

use App\Models\Lead;
use App\Models\SiteSetting;
use App\Models\User;
use App\Notifications\NewLeadNotification;
use Illuminate\Support\Facades\Notification;

/**
 * The e-mails about a visit request, through the queue: a new request goes
 * to the site's general e-mail (internal, from the site settings) and to
 * the assigned advisor; a reassigned one, to the new advisor. With no one
 * to tell, the request is only in the panel.
 */
class NotifyAboutLead
{
    public function newRequest(Lead $lead): void
    {
        $generalEmail = SiteSetting::current()->contact_email;

        if ($generalEmail !== null) {
            Notification::route('mail', $generalEmail)->notify(new NewLeadNotification($lead, assignedToYou: false));
        }

        $this->advisor($lead);
    }

    public function assigned(Lead $lead): void
    {
        $this->advisor($lead);
    }

    private function advisor(Lead $lead): void
    {
        $advisor = $lead->assigned_user_id === null ? null : User::query()->find($lead->assigned_user_id);

        if ($advisor !== null && $advisor->isActive()) {
            $advisor->notify(new NewLeadNotification($lead, assignedToYou: true));
        }
    }
}
