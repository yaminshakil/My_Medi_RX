<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a doctor whether the account was approved. */
class DoctorReviewed extends Notification
{
    public function __construct(private readonly bool $approved, private readonly ?string $reason = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title())->line($this->message())->action('Open MediRx', route('doctor.verification.show'));
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type'        => 'doctor_reviewed',
            'title'       => $this->title(),
            'message'     => $this->message(),
            'icon'        => 'stethoscope',
            'colorHex'    => $this->approved ? '#4CAF50' : '#E53935',
            'actionRoute' => route($this->approved ? 'dashboard' : 'doctor.verification.show', absolute: false),
        ];
    }

    private function title(): string
    {
        return $this->approved ? 'Your doctor account is approved' : 'Your doctor account needs a change';
    }

    private function message(): string
    {
        return $this->approved
            ? 'You can now see patients and write prescriptions.'
            : "Your account was not approved yet. Reason: {$this->reason} Correct it and send the document again.";
    }
}
