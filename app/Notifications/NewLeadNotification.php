<?php

namespace App\Notifications;

use App\Models\Lead;
use App\Support\ColombianPhone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notice of a visit request: the project (and unit), the visitor's name
 * and mobile, the preference and a link to the panel. Never the message
 * or the visitor's e-mail: the mailbox keeps the least. Queued; a request
 * deleted before the queue runs sends nothing.
 */
class NewLeadNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly Lead $lead, public readonly bool $assignedToYou) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $lead = $this->lead;
        $place = $lead->unit === null
            ? $lead->project->name
            : __(':unit in :project', ['unit' => $lead->unit->code, 'project' => $lead->project->name]);

        return (new MailMessage)
            ->subject(__('Visit request: :place', ['place' => $place]))
            ->line($this->assignedToYou
                ? __('A visit request was assigned to you.')
                : __('A new visit request arrived from the website.'))
            ->line(__('Project: :place', ['place' => $place]))
            ->line(__('Name: :name', ['name' => $lead->name]))
            ->line(__('Mobile: :phone', ['phone' => ColombianPhone::format($lead->phone)]))
            ->line(__('Preference: :preference', ['preference' => $lead->preference->label()]))
            ->action(__('See the request'), route('leads.show', $lead));
    }
}
