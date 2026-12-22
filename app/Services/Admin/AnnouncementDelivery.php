<?php

namespace App\Services\Admin;

use App\Jobs\SendFirebasePushNotification;
use App\Models\Announcement;
use App\Models\FirebaseDeviceToken;
use App\Models\User;
use App\Notifications\AnnouncementNotice;
use App\Services\WebPush\WebPushService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sends an announcement to everyone in its group: in the notification centre,
 * and as a push alert to the phones and browsers that switched alerts on.
 */
class AnnouncementDelivery
{
    public function __construct(private readonly WebPushService $webPush) {}

    /**
     * @return Builder<User>
     */
    public function recipients(string $audience): Builder
    {
        $role = Announcement::AUDIENCES[$audience];

        return User::query()
            ->where('status', 'active')
            ->when($role !== null, fn (Builder $query) => $query->whereHas('roles', fn (Builder $query) => $query->where('name', $role)));
    }

    /** Sends whatever is due. Each announcement goes out once, even when two requests ask at the same moment. */
    public function sendDue(): int
    {
        $due = Announcement::query()->current()->where('send_notification', true)->whereNull('notified_at')->pluck('id');

        return $due->sum(fn (int $id): int => $this->send($id));
    }

    /**
     * Scheduled announcements leave on time even where no scheduled task runs:
     * any visit to the site sends what is due, at most once a minute.
     */
    public function sendDueAfterResponse(): void
    {
        if (Cache::add('announcements-due-check', true, 60)) {
            defer(fn () => rescue(fn () => $this->sendDue()));
        }
    }

    private function send(int $id): int
    {
        // Claimed first, so nobody is told twice.
        if (Announcement::query()->whereKey($id)->whereNull('notified_at')->update(['notified_at' => now()]) === 0) {
            return 0;
        }

        $announcement = Announcement::query()->findOrFail($id);
        $count = 0;

        $this->recipients($announcement->audience)->select(['id', 'locale'])->without(['profileImage'])
            ->chunkById(500, function (Collection $users) use ($announcement, &$count): void {
                DB::table('notifications')->insert($users->map(fn (User $user): array => [
                    'id'              => (string) Str::uuid(),
                    'type'            => AnnouncementNotice::class,
                    'notifiable_type' => $user->getMorphClass(),
                    'notifiable_id'   => $user->id,
                    'data'            => json_encode((new AnnouncementNotice($announcement, $user->locale ?? 'en'))->toDatabase($user), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ])->all());
                $count += $users->count();

                rescue(fn () => $this->push($announcement, $users));
            });

        $announcement->forceFill(['notified_count' => $count])->save();

        return $count;
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function push(Announcement $announcement, Collection $users): void
    {
        $url = $announcement->link ?: route('dashboard', absolute: false);

        foreach ($users as $user) {
            $text = $announcement->inLanguage($user->locale ?? 'en');
            rescue(fn () => $this->webPush->notify($user, ['title' => $text['title'], 'body' => Str::limit($text['body'], 180), 'url' => $url, 'tag' => "announcement-{$announcement->id}"]));
        }

        if (blank(config('services.firebase.credentials'))) {
            return;
        }

        $languages = $users->pluck('locale', 'id');

        foreach (FirebaseDeviceToken::query()->whereIn('user_id', $users->modelKeys())->get(['id', 'user_id']) as $device) {
            $text = $announcement->inLanguage($languages[$device->user_id] ?? 'en');
            rescue(fn () => SendFirebasePushNotification::dispatch($device->id, $text['title'], Str::limit($text['body'], 180), ['type' => 'announcement', 'actionRoute' => $url]));
        }
    }
}
