<?php

namespace App\Notifications;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Invitation $invitation,
        public string $url,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $inviter = $this->invitation->invitedBy?->name;

        return (new MailMessage)
            ->subject(__('You are invited to :app', ['app' => config('app.name')]))
            ->line($inviter
                ? __(':name invited you to join :app.', ['name' => $inviter, 'app' => config('app.name')])
                : __('You are invited to join :app.', ['app' => config('app.name')]))
            ->action(__('Accept invitation'), $this->url)
            ->line(__('This link works once and expires in :days days.', ['days' => Invitation::VALID_DAYS]));
    }
}
