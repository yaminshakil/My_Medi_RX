<?php

namespace App\Notifications;

use App\Models\Announcement;
use Illuminate\Notifications\Notification;

/** An administrator's message in the notification centre. */
class AnnouncementNotice extends Notification
{
    public function __construct(private readonly Announcement $announcement, private readonly string $language = 'en') {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $text = $this->announcement->inLanguage($this->language);

        return [
            'type'     => 'announcement',
            'title'    => $text['title'],
            'message'  => $text['body'],
            'icon'     => 'megaphone',
            'colorHex' => match ($this->announcement->level) {
                'critical' => '#E53935',
                'warning'  => '#FB8C00',
                'success'  => '#4CAF50',
                default    => '#1E88E5',
            },
            'actionRoute' => $this->announcement->link ?: route('dashboard', absolute: false),
        ];
    }
}
