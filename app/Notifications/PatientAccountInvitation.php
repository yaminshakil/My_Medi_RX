<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientAccountInvitation extends Notification
{
    public function __construct(private readonly string $patientName, private readonly string $link, private readonly int $days) {}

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
            ->subject('Your patient account is ready')
            ->greeting("Hello {$this->patientName},")
            ->line('Your doctor has added you as a patient. Choose a password to see your prescriptions and medicine reminders.')
            ->action('Open my account', $this->link)
            ->line("This private link works once, for {$this->days} days. Do not forward it.")
            ->line('If you have not visited a doctor who uses this service, ignore this email.');
    }
}
