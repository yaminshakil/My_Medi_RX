<?php

namespace App\Notifications;

use App\Models\Hospital;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Lets a new receptionist or nurse choose a password. */
class HospitalStaffInvited extends Notification
{
    use Queueable;

    public function __construct(private readonly Hospital $hospital, private readonly string $passwordToken) {}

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
            ->subject("{$this->hospital->hospital_name} has made an account for you")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->hospital->hospital_name} has added you to its team. Choose a password to start.")
            ->action('Choose a password', route('password.reset', ['token' => $this->passwordToken, 'email' => $notifiable->getEmailForPasswordReset()]))
            ->line('The link works for a short time. After that, use "Forgot password" on the sign-in page with this email address.')
            ->line('If you do not work at this hospital, please contact them.');
    }
}
