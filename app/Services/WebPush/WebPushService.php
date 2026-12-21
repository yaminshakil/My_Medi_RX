<?php

namespace App\Services\WebPush;

use App\Jobs\SendWebPushNotification;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Alerts that appear on the phone's lock screen or the computer, even when the site is closed.
 */
class WebPushService
{
    /** Only the browser makers' push servers may be contacted. */
    private const PUSH_HOSTS = '/(^|\.)(fcm\.googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$/';

    private const SECONDS_TO_KEEP = 7200;

    public function isConfigured(): bool
    {
        return filled(config('services.web_push.public_key')) && filled(config('services.web_push.private_key'));
    }

    public static function isPushServer(string $endpoint): bool
    {
        return parse_url($endpoint, PHP_URL_SCHEME) === 'https'
            && parse_url($endpoint, PHP_URL_PORT) === null
            && preg_match(self::PUSH_HOSTS, strtolower((string) parse_url($endpoint, PHP_URL_HOST))) === 1;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public function notify(User $user, array $message): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        foreach ($user->pushSubscriptions()->pluck('id') as $id) {
            SendWebPushNotification::dispatch((int) $id, $message);
        }
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public function send(PushSubscription $subscription, array $message): void
    {
        if (! $this->isConfigured() || ! self::isPushServer($subscription->endpoint)) {
            return;
        }

        $response = Http::withHeaders([
            'Authorization' => WebPushCrypto::authorization(
                $subscription->endpoint,
                config('app.url'),
                config('services.web_push.public_key'),
                config('services.web_push.private_key'),
            ),
            'Content-Encoding' => 'aes128gcm',
            'TTL'              => (string) self::SECONDS_TO_KEEP,
            'Urgency'          => 'high',
        ])
            ->withBody(
                WebPushCrypto::encrypt(json_encode($message, JSON_THROW_ON_ERROR), $subscription->public_key, $subscription->auth_token),
                'application/octet-stream',
            )
            ->withoutRedirecting()
            ->timeout(15)
            ->post($subscription->endpoint);

        // The browser was removed or the alerts were switched off there.
        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();

            return;
        }

        if ($response->failed()) {
            Log::warning('A push alert was not accepted.', ['subscription_id' => $subscription->id, 'status' => $response->status()]);
        }

        if ($response->serverError() || $response->status() === 429) {
            $response->throw();
        }
    }
}
