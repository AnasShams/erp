<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification
{
    public function __construct(private string $url, private string $organization, private string $inviter)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->inviter} invited you to {$this->organization}")
            ->line("{$this->inviter} invited you to join {$this->organization} on ".config('erp.brand').".")
            ->action('Accept the invitation', $this->url)
            ->line('The link works once and expires in 7 days. If you were not expecting this, ignore this email.');
    }
}
