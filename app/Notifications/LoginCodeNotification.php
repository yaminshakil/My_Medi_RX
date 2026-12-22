<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoginCodeNotification extends Notification
{
    public function __construct(public readonly string $code, private readonly int $minutes) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your sign-in code')
            ->line('Use this code to sign in:')
            ->line("**{$this->code}**")
            ->line("It works once, for {$this->minutes} minutes. Never share it with anyone.")
            ->line('If you did not ask for it, ignore this email. Nobody can sign in without the code.');
    }
}
