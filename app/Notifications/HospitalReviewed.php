<?php

namespace App\Notifications;

use App\Models\Hospital;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the hospital's account what the administrator decided. */
class HospitalReviewed extends Notification
{
    public function __construct(private readonly Hospital $hospital, private readonly ?string $reason = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->message())
            ->action('Open my hospital', route('hospital.verification', $this->hospital->uuid));
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type'        => 'hospital_reviewed',
            'title'       => $this->title(),
            'message'     => $this->message(),
            'icon'        => 'building2',
            'colorHex'    => $this->hospital->isApproved() ? '#4CAF50' : '#E53935',
            'actionRoute' => route('hospital.verification', $this->hospital->uuid, false),
        ];
    }

    private function title(): string
    {
        return match ($this->hospital->verification_status) {
            'approved'  => 'Your hospital is approved',
            'suspended' => 'Your hospital is suspended',
            default     => 'Your hospital needs a change',
        };
    }

    private function message(): string
    {
        $name = $this->hospital->hospital_name;

        return match ($this->hospital->verification_status) {
            'approved'  => "{$name} is approved. You can now manage departments, doctors, patients and appointments.",
            'suspended' => "{$name} is suspended, so its pages are closed. Please contact support.",
            default     => "{$name} was not approved yet. Reason: ".($this->reason ?: 'please check your documents').' Upload a corrected document to be reviewed again.',
        };
    }
}
