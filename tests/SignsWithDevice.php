<?php

namespace Tests;

use App\Models\User;
use App\Services\WebPush\WebPushCrypto;
use OpenSSLAsymmetricKey;

/**
 * Answers like a phone after a fingerprint or face check.
 */
trait SignsWithDevice
{
    private OpenSSLAsymmetricKey $deviceKey;

    private int $deviceCounter = 1;

    private function addDeviceFor(User $user, string $password = 'password'): void
    {
        config(['app.url' => 'https://medirx.test']);
        $this->deviceKey = openssl_pkey_get_private(WebPushCrypto::decode(WebPushCrypto::createKeys()['private']));
        $publicKey = openssl_pkey_get_details($this->deviceKey)['key'];

        $this->actingAs($user)->postJson(route('devices.store'), [
            'password'           => $password,
            'credential_id'      => 'device-1',
            'public_key'         => WebPushCrypto::encode(base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $publicKey))),
            'client_data'        => $this->clientData('webauthn.create', $this->postJson(route('devices.challenge'))->json('challenge')),
            'authenticator_data' => WebPushCrypto::encode($this->authenticatorData()),
            'device_name'        => 'My phone',
        ])->assertCreated();
    }

    /**
     * @return array{credential_id: string, client_data: string, authenticator_data: string, signature: string}
     */
    private function deviceAnswer(string $challenge, ?OpenSSLAsymmetricKey $key = null): array
    {
        $clientData = $this->clientData('webauthn.get', $challenge);
        $this->deviceCounter++;
        $authenticator = $this->authenticatorData();
        openssl_sign($authenticator.hash('sha256', WebPushCrypto::decode($clientData), true), $signature, $key ?? $this->deviceKey, OPENSSL_ALGO_SHA256);

        return [
            'credential_id'      => 'device-1',
            'client_data'        => $clientData,
            'authenticator_data' => WebPushCrypto::encode($authenticator),
            'signature'          => WebPushCrypto::encode($signature),
        ];
    }

    private function clientData(string $type, string $challenge): string
    {
        return WebPushCrypto::encode(json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => 'https://medirx.test', 'crossOrigin' => false]));
    }

    private function authenticatorData(): string
    {
        return hash('sha256', 'medirx.test', true).chr(0x05).pack('N', $this->deviceCounter);
    }
}
