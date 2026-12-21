<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\WebPush\WebPushCrypto;
use App\Services\WebPush\WebPushService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', function (string $attribute, mixed $value, Closure $fail): void {
                if (! WebPushService::isPushServer((string) $value)) {
                    $fail('This browser is not supported.');
                }
            }],
            'keys.p256dh' => ['required', 'string', 'max:200', function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    WebPushCrypto::publicKey(WebPushCrypto::decode((string) $value));
                } catch (Throwable) {
                    $fail('This browser is not supported.');
                }
            }],
            'keys.auth' => ['required', 'string', 'max:100'],
        ]);

        // A shared phone belongs to whoever switched alerts on last.
        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id'    => $request->user()->id,
                'endpoint'   => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
            ],
        );

        return response()->json(['message' => 'Alerts are on for this device.'], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        $request->user()->pushSubscriptions()->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();

        return response()->json(['message' => 'Alerts are off for this device.']);
    }
}
