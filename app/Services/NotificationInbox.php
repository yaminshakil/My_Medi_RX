<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ApiPostActionNotification;
use App\Notifications\PostActionNotification;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;

/** The notifications the website shows a person. */
class NotificationInbox
{
    /** "Your action is done" receipts. They would push the ones that matter out of sight. */
    private const RECEIPTS = [PostActionNotification::class, ApiPostActionNotification::class];

    private const IN_THE_BOX = 10;

    /**
     * @return MorphMany<DatabaseNotification, User>
     */
    public function for(User $user): MorphMany
    {
        return $user->notifications()->whereNotIn('type', self::RECEIPTS);
    }

    /**
     * What the bell shows: the newest unread ones.
     *
     * @return array{unread_count: int, items: list<array{id: string, title: string, message: string, url: string|null, created_at: string|null, is_read: bool}>}
     */
    public function summary(?User $user): array
    {
        if ($user === null) {
            return ['unread_count' => 0, 'items' => []];
        }

        $unread = $this->for($user)->whereNull('read_at');

        return [
            'unread_count' => $unread->clone()->count(),
            'items'        => $unread->limit(self::IN_THE_BOX)->get()->map($this->present(...))->all(),
        ];
    }

    /**
     * @return array{id: string, title: string, message: string, url: string|null, created_at: string|null, is_read: bool}
     */
    public function present(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id'         => $notification->id,
            'title'      => BanglaText::notification($data['title'] ?? BanglaText::choose('Notification', 'নোটিফিকেশন')),
            'message'    => BanglaText::notification($data['message'] ?? ''),
            'url'        => $data['url'] ?? $data['actionRoute'] ?? null,
            'created_at' => $notification->created_at?->toJSON(),
            'is_read'    => $notification->read_at !== null,
        ];
    }
}
