<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Services\WebPush\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWebPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /**
     * @param  array<string, mixed>  $message
     */
    public function __construct(public int $subscriptionId, public array $message) {}

    public function handle(WebPushService $push): void
    {
        $subscription = PushSubscription::query()->find($this->subscriptionId);

        if ($subscription) {
            $push->send($subscription, $this->message);
        }
    }
}
