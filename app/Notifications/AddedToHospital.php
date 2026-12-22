<?php

namespace App\Notifications;

use App\Models\Hospital;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a doctor that a hospital has listed them. A doctor who had no account
 * also gets a link to choose a password.
 */
class AddedToHospital extends Notification
{
    public function __construct(private readonly Hospital $hospital, private readonly ?string $passwordToken = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->hospital->hospital_name} has added you as a doctor")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->hospital->hospital_name} has added you to its list of doctors, so patients can book you there.");

        if ($this->passwordToken !== null) {
            return $mail
                ->line('An account was made for you. Choose a password to start.')
                ->action('Choose a password', route('password.reset', ['token' => $this->passwordToken, 'email' => $notifiable->getEmailForPasswordReset()]))
                ->line('The link works for a short time. After that, use "Forgot password" on the sign-in page with this email address.')
                ->line('If you do not work at this hospital, please contact them.');
        }

        return $mail
            ->action('See my chambers', route('chambers.index'))
            ->line('If you do not work at this hospital, please contact them.');
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type'        => 'added_to_hospital',
            'title'       => 'A hospital has added you',
            'message'     => "{$this->hospital->hospital_name} has added you to its list of doctors. If you do not work there, please contact them.",
            'icon'        => 'building2',
            'colorHex'    => '#1E88E5',
            'actionRoute' => route('chambers.index', absolute: false),
        ];
    }
}
