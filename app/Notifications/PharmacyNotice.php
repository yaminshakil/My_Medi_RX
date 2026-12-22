<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A short message about a pharmacy, its stock or a prescription sent to it. */
class PharmacyNotice extends Notification
{
    public function __construct(
        public readonly string $type,
        public readonly string $title,
        public readonly string $message,
        public readonly string $path,
        public readonly string $color = '#1E88E5',
        public readonly bool $email = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->email ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title)->line($this->message)->action('Open MediRx', url($this->path));
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type'        => $this->type,
            'title'       => $this->title,
            'message'     => $this->message,
            'icon'        => 'pill',
            'colorHex'    => $this->color,
            'actionRoute' => $this->path,
        ];
    }
}
