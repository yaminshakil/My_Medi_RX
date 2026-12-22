<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CaregiverInvitation extends Notification
{
    public function __construct(private readonly string $patientName) {}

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
            ->subject('Someone wants to share their medicines with you')
            ->line("{$this->patientName} invited you to see their active prescriptions and medicine times. You will be able to look, not change anything.")
            ->line('Sign in, or register as a patient, with this email address. Then accept the invitation on the Family page.')
            ->action('Open the Family page', route('patient.care.family'))
            ->line('If you do not know this person, ignore this email.');
    }
}
