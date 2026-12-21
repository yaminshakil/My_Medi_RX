<?php

namespace Tests\Feature\Patient;

use App\Models\Patient;
use App\Models\User;
use App\Services\WebPush\WebPushCrypto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RecordsLockTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://medirx.test';

    private User $user;

    private OpenSSLAsymmetricKey $phone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.url' => self::SITE]);
        Role::firstOrCreate(['name' => 'Patient', 'guard_name' => 'web']);
        $this->user = User::factory()->create(['password' => 'Correct-Horse-1']);
        $this->user->assignRole('Patient');
        Patient::factory()->create(['user_id' => $this->user->id]);
        $this->phone = openssl_pkey_get_private(WebPushCrypto::decode(WebPushCrypto::createKeys()['private']));
        $this->actingAs($this->user);
    }

    public function test_records_open_normally_without_the_lock(): void
    {
        $this->get('/patient/medicines')->assertOk();
    }

    public function test_a_fingerprint_locks_and_unlocks_health_records(): void
    {
        $this->register()->assertCreated();
        $this->assertTrue($this->user->fresh()->records_lock);
        $this->get('/patient/medicines')->assertOk();

        $this->travel(16)->minutes();
        $this->get('/patient/medicines')->assertRedirect('/patient/security/unlock');
        $this->getJson('/patient/data/medicines')->assertStatus(423);
        $this->get('/admin/prescriptions')->assertRedirect('/patient/security/unlock');

        $this->unlock(counter: 2)->assertOk();
        $this->get('/patient/medicines')->assertOk();
    }

    public function test_someone_elses_or_an_altered_answer_does_not_unlock(): void
    {
        $this->register()->assertCreated();
        $this->travel(16)->minutes();

        $stranger = openssl_pkey_get_private(WebPushCrypto::decode(WebPushCrypto::createKeys()['private']));
        $this->unlock(counter: 2, key: $stranger)->assertUnprocessable();
        $this->unlock(counter: 2, origin: 'https://evil.test')->assertUnprocessable();
        $this->unlock(counter: 2, flags: 0x01)->assertUnprocessable();
        // The same counter again means a copied key.
        $this->unlock(counter: 1)->assertUnprocessable();
        $this->get('/patient/medicines')->assertRedirect('/patient/security/unlock');
    }

    public function test_an_answer_cannot_be_used_twice(): void
    {
        $this->register()->assertCreated();
        $challenge = $this->challenge();
        $answer = $this->signedAnswer($challenge, 2);

        $this->postJson('/patient/security/unlock/device', $answer)->assertOk();
        $this->postJson('/patient/security/unlock/device', $answer)->assertUnprocessable();
    }

    public function test_adding_a_fingerprint_and_switching_the_lock_off_need_the_password(): void
    {
        $this->register(password: 'wrong')->assertUnprocessable();
        $this->assertDatabaseCount('passkeys', 0);

        $this->register()->assertCreated();
        $this->putJson('/patient/security', ['password' => 'wrong', 'locked' => false])->assertUnprocessable();
        $this->assertTrue($this->user->fresh()->records_lock);
        $this->put('/patient/security', ['password' => 'Correct-Horse-1', 'locked' => false])->assertRedirect();
        $this->assertFalse($this->user->fresh()->records_lock);
    }

    public function test_the_password_unlocks_when_the_fingerprint_does_not_work(): void
    {
        $this->user->forceFill(['records_lock' => true])->save();
        $this->get('/patient/records')->assertRedirect('/patient/security/unlock');

        $this->post('/patient/security/unlock', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/patient/security/unlock', ['password' => 'Correct-Horse-1'])->assertRedirect('/patient/records');
        $this->get('/patient/records')->assertOk();
    }

    private function register(string $password = 'Correct-Horse-1'): TestResponse
    {
        $publicKey = openssl_pkey_get_details($this->phone)['key'];

        return $this->postJson('/patient/security/devices', [
            'password'           => $password,
            'credential_id'      => 'device-1',
            'public_key'         => WebPushCrypto::encode(base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $publicKey))),
            'client_data'        => $this->clientData('webauthn.create', $this->challenge()),
            'authenticator_data' => WebPushCrypto::encode($this->authenticatorData(1)),
            'device_name'        => 'My phone',
        ]);
    }

    private function unlock(int $counter, ?OpenSSLAsymmetricKey $key = null, string $origin = self::SITE, int $flags = 0x05): TestResponse
    {
        return $this->postJson('/patient/security/unlock/device', $this->signedAnswer($this->challenge(), $counter, $key, $origin, $flags));
    }

    private function challenge(): string
    {
        return $this->postJson('/patient/security/challenge')->assertOk()->json('challenge');
    }

    /**
     * @return array<string, string>
     */
    private function signedAnswer(string $challenge, int $counter, ?OpenSSLAsymmetricKey $key = null, string $origin = self::SITE, int $flags = 0x05): array
    {
        $clientData = $this->clientData('webauthn.get', $challenge, $origin);
        $authenticator = $this->authenticatorData($counter, $flags);
        openssl_sign($authenticator.hash('sha256', WebPushCrypto::decode($clientData), true), $signature, $key ?? $this->phone, OPENSSL_ALGO_SHA256);

        return [
            'credential_id'      => 'device-1',
            'client_data'        => $clientData,
            'authenticator_data' => WebPushCrypto::encode($authenticator),
            'signature'          => WebPushCrypto::encode($signature),
        ];
    }

    private function clientData(string $type, string $challenge, string $origin = self::SITE): string
    {
        return WebPushCrypto::encode(json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false]));
    }

    private function authenticatorData(int $counter, int $flags = 0x05): string
    {
        return hash('sha256', 'medirx.test', true).chr($flags).pack('N', $counter);
    }
}
