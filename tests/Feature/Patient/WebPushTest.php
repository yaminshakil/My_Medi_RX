<?php

namespace Tests\Feature\Patient;

use App\Jobs\SendWebPushNotification;
use App\Models\MedicationLog;
use App\Models\Patient;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\WebPush\WebPushCrypto;
use App\Services\WebPush\WebPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER_KEY = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';

    private const AUTH_SECRET = 'BTBZMqHH6r4Tts7J_aSIgg';

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/device-1';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 08:00:00');
        $keys = WebPushCrypto::createKeys();
        config(['services.web_push.public_key' => $keys['public'], 'services.web_push.private_key' => $keys['private']]);
        $this->user = User::factory()->create();
        Patient::factory()->create(['user_id' => $this->user->id]);
    }

    public function test_messages_are_encrypted_exactly_as_in_the_standard(): void
    {
        // The worked example in RFC 8291, section 5.
        $serverPoint = WebPushCrypto::decode('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
        $der = hex2bin('30770201010420').WebPushCrypto::decode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw')
            .hex2bin('a00a06082a8648ce3d030107a144034200').$serverPoint;
        $serverKey = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n").'-----END EC PRIVATE KEY-----');

        $encrypted = WebPushCrypto::encryptWith(
            'When I grow up, I want to be a watermelon',
            WebPushCrypto::decode(self::BROWSER_KEY),
            WebPushCrypto::decode(self::AUTH_SECRET),
            $serverKey,
            WebPushCrypto::decode('DGv6ra1nlYgDCS1FRnbzlw'),
        );

        $this->assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            WebPushCrypto::encode($encrypted),
        );
    }

    public function test_an_alert_is_signed_by_this_server(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);

        app(WebPushService::class)->send($this->subscription(), ['title' => 'Hello']);

        Http::assertSent(function (Request $request): bool {
            $this->assertSame(1, preg_match('/^vapid t=([^.]+\.[^.]+)\.([^,]+), k=(.+)$/', $request->header('Authorization')[0], $parts));
            [, $signed, $signature, $publicKey] = $parts;
            $raw = WebPushCrypto::decode($signature);
            $this->assertSame(64, strlen($raw));
            $number = function (string $bytes): string {
                $bytes = ltrim($bytes, "\0");
                $bytes = ord($bytes[0]) > 127 ? "\0".$bytes : $bytes;

                return "\2".chr(strlen($bytes)).$bytes;
            };
            $body = $number(substr($raw, 0, 32)).$number(substr($raw, 32));

            return openssl_verify($signed, "\x30".chr(strlen($body)).$body, WebPushCrypto::publicKey(WebPushCrypto::decode($publicKey)), OPENSSL_ALGO_SHA256) === 1
                && $request->header('Content-Encoding')[0] === 'aes128gcm'
                && ! str_contains($request->body(), 'Hello');
        });
    }

    public function test_a_browser_that_is_gone_is_forgotten(): void
    {
        Http::fake(['*' => Http::response('', 410)]);

        app(WebPushService::class)->send($this->subscription(), ['title' => 'Hello']);

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_a_device_can_be_added_and_removed(): void
    {
        $device = ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => self::BROWSER_KEY, 'auth' => self::AUTH_SECRET]];

        $this->actingAs($this->user)->postJson('/push-subscriptions', $device)->assertCreated();
        $this->actingAs($this->user)->postJson('/push-subscriptions', $device)->assertCreated();
        $this->assertDatabaseCount('push_subscriptions', 1);

        $this->actingAs(User::factory()->create())->deleteJson('/push-subscriptions', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);

        $this->actingAs($this->user)->deleteJson('/push-subscriptions', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_only_push_servers_of_browsers_are_accepted(): void
    {
        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.evil.test/x', 'https://fcm.googleapis.com:8080/x'] as $endpoint) {
            $this->actingAs($this->user)
                ->postJson('/push-subscriptions', ['endpoint' => $endpoint, 'keys' => ['p256dh' => self::BROWSER_KEY, 'auth' => self::AUTH_SECRET]])
                ->assertUnprocessable();
        }

        $this->actingAs($this->user)
            ->postJson('/push-subscriptions', ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'nonsense', 'auth' => self::AUTH_SECRET]])
            ->assertUnprocessable();
    }

    public function test_a_dose_reminder_has_buttons_that_work_without_signing_in(): void
    {
        $dose = $this->dose();
        $this->subscription();
        $this->user->forceFill(['locale' => 'bn'])->save();
        Queue::fake([SendWebPushNotification::class]);
        Notification::fake();

        $this->artisan('medications:send-dose-reminders');

        $message = Queue::pushed(SendWebPushNotification::class)->sole()->message;
        $this->assertSame(__('reminders.dose_title', [], 'bn'), $message['title']);
        $links = collect($message['actions'])->pluck('url', 'action');

        $this->postJson($links['snooze'])->assertOk()->assertJsonPath('message', __('reminders.snooze_done', [], 'bn'));
        $this->assertSame('snoozed', $dose->fresh()->status);
        $this->postJson($links['taken'])->assertOk();
        $this->assertSame('taken', $dose->fresh()->status);
        $this->assertSame(9, $dose->medication->fresh()->remaining_quantity);
        $this->postJson($links['snooze'])->assertUnprocessable();
    }

    public function test_a_changed_or_old_button_link_is_refused(): void
    {
        $dose = $this->dose();
        $link = URL::temporarySignedRoute('medication-doses.respond', now()->addMinutes(120), ['log' => $dose->id, 'action' => 'snooze'], absolute: false);

        $this->postJson("/medication-doses/{$dose->id}/taken")->assertForbidden();
        $this->postJson(str_replace('/snooze?', '/taken?', $link))->assertForbidden();
        $this->travel(121)->minutes();
        $this->postJson($link)->assertForbidden();
        $this->assertSame('upcoming', $dose->fresh()->status);
    }

    private function subscription(): PushSubscription
    {
        return $this->user->pushSubscriptions()->create([
            'endpoint'      => self::ENDPOINT,
            'endpoint_hash' => hash('sha256', self::ENDPOINT),
            'public_key'    => self::BROWSER_KEY,
            'auth_token'    => self::AUTH_SECRET,
        ]);
    }

    private function dose(): MedicationLog
    {
        $medication = $this->user->patient->medications()->create([
            'medicine_name' => 'Napa', 'source' => 'manual', 'start_date' => '2026-12-21', 'status' => 'active', 'remaining_quantity' => 10,
        ]);
        $schedule = $medication->schedules()->create([
            'scheduled_time' => '08:00', 'dose_amount' => 1, 'dose_unit' => 'tablet', 'start_date' => '2026-12-21', 'is_active' => true,
        ]);

        return MedicationLog::query()->create([
            'patient_id'             => $medication->patient_id,
            'patient_medication_id'  => $medication->id,
            'medication_schedule_id' => $schedule->id,
            'scheduled_date'         => '2026-12-21',
            'scheduled_at'           => '2026-12-21 08:00:00',
            'status'                 => 'upcoming',
        ]);
    }
}
