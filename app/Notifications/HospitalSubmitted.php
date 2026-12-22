<?php

namespace App\Notifications;

use App\Models\Hospital;
use Illuminate\Notifications\Notification;

/** Tells administrators that a hospital's documents are waiting for a check. */
class HospitalSubmitted extends Notification
{
    public function __construct(private readonly Hospital $hospital) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type'        => 'hospital_submitted',
            'title'       => 'Hospital waiting for approval',
            'message'     => "{$this->hospital->hospital_name} has uploaded documents to check.",
            'icon'        => 'building2',
            'colorHex'    => '#1E88E5',
            'actionRoute' => route('hospital.verification', $this->hospital->uuid, false),
        ];
    }
}
