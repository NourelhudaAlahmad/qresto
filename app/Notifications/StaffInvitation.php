<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly int $expiresInMinutes,
        public readonly string $invitedBy,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(User $notifiable): string
    {
        return route('staff.invitation.show', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $hours = intdiv($this->expiresInMinutes, 60);

        return (new MailMessage)
            ->subject(__('mail.invitation.subject'))
            ->greeting(__('mail.invitation.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.invitation.added', ['inviter' => $this->invitedBy]))
            ->action(__('mail.invitation.action'), $this->url($notifiable))
            ->line(__('mail.invitation.expires', ['hours' => $hours]));
    }
}
