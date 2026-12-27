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
     * What the bell shows: the unread ones, then the newest of the rest.
     *
     * @return array{unread_count: int, items: list<array{id: string, type: string, title: string, message: string, color: string|null, url: string|null, created_at: string|null, is_read: bool}>}
     */
    public function summary(?User $user): array
    {
        if ($user === null) {
            return ['unread_count' => 0, 'items' => []];
        }

        return [
            'unread_count' => $this->for($user)->whereNull('read_at')->count(),
            'items'        => $this->for($user)
                ->reorder()->orderByRaw('read_at is not null')->latest()
                ->limit(self::IN_THE_BOX)->get()->map($this->present(...))->all(),
        ];
    }

    /**
     * @return array{id: string, type: string, title: string, message: string, color: string|null, url: string|null, created_at: string|null, is_read: bool}
     */
    public function present(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id'         => $notification->id,
            'type'       => $data['type'] ?? '',
            'title'      => BanglaText::notification($data['title'] ?? BanglaText::choose('Notification', 'নোটিফিকেশন')),
            'message'    => BanglaText::notification($data['message'] ?? ''),
            'color'      => $data['colorHex'] ?? null,
            'url'        => $this->page($data),
            'created_at' => $notification->created_at?->toJSON(),
            'is_read'    => $notification->read_at !== null,
        ];
    }

    /**
     * The website page a notification opens. Some were written with the phone app's address, or with none.
     *
     * @param  array<string, mixed>  $data
     */
    private function page(array $data): ?string
    {
        $url = $data['url'] ?? $data['actionRoute'] ?? null;

        return match ($data['type'] ?? null) {
            'prescription_issued'                    => route('prescriptions.index', absolute: false),
            'medication_reminder', 'refill_reminder' => route('patient.care.medicines', absolute: false),
            'vaccination_reminder'                   => route('patient.care.vaccinations', absolute: false),
            default                                  => $url === '#' ? null : $url,
        };
    }
}
