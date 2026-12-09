<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitation e-mail with the link to set the password. Queued: in production
 * the queue is processed from schedule:run (there is no permanent worker).
 */
class UserInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $hours = (int) round(config()->integer('auth.passwords.invitations.expire') / 60);

        return (new MailMessage)
            ->subject(__('Invitation to :app', ['app' => config('app.name')]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('You have been invited to the :app panel as :role.', [
                'app' => config('app.name'),
                'role' => $notifiable->role->label(),
            ]))
            ->action(__('Set my password'), $this->acceptUrl($notifiable))
            ->line(__('This link expires in :hours hours. If it expires, ask an administrator to send a new invitation.', ['hours' => $hours]))
            ->line(__('If you were not expecting this invitation, you can ignore this e-mail.'));
    }

    public function acceptUrl(User $notifiable): string
    {
        return route('invitation.accept', [
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);
    }
}
