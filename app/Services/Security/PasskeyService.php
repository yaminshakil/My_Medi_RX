<?php

namespace App\Services\Security;

use App\Models\Passkey;
use App\Models\User;
use App\Services\WebPush\WebPushCrypto;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fingerprint and face unlock (WebAuthn). The fingerprint or face never leaves
 * the phone: the phone checks it, then signs a one-time challenge.
 */
class PasskeyService
{
    private const CHALLENGE = 'passkey_challenge';

    private const CHALLENGE_SECONDS = 180;

    private const USER_PRESENT = 0x01;

    private const USER_VERIFIED = 0x04;

    /** ES256, and RS256 for Windows Hello. */
    public const ALGORITHMS = [-7, -257];

    /** What a device sends to prove itself. */
    public const ANSWER_RULES = [
        'credential_id'      => ['required', 'string', 'max:512'],
        'client_data'        => ['required', 'string', 'max:4000'],
        'authenticator_data' => ['required', 'string', 'max:4000'],
        'signature'          => ['required', 'string', 'max:2000'],
    ];

    /** What a device sends to be added. */
    public const REGISTER_RULES = [
        'credential_id'      => ['required', 'string', 'max:512'],
        'public_key'         => ['required', 'string', 'max:2000'],
        'client_data'        => ['required', 'string', 'max:4000'],
        'authenticator_data' => ['required', 'string', 'max:4000'],
        'device_name'        => ['nullable', 'string', 'max:100'],
    ];

    public function challenge(Session $session): string
    {
        $challenge = WebPushCrypto::encode(random_bytes(32));
        $session->put(self::CHALLENGE, ['value' => $challenge, 'expires' => now()->addSeconds(self::CHALLENGE_SECONDS)->timestamp]);

        return $challenge;
    }

    public function siteId(): string
    {
        return (string) parse_url(config('app.url'), PHP_URL_HOST);
    }

    /**
     * What the browser needs to ask for a fingerprint or face. Without a user, any device already added may answer.
     *
     * @return array{challenge: string, site: array{id: string, name: string}, user: array{id: string, name: string}|null, algorithms: list<int>, credentials: Collection<int, string>}
     */
    public function options(Session $session, ?User $user = null): array
    {
        return [
            'challenge'   => $this->challenge($session),
            'site'        => ['id' => $this->siteId(), 'name' => config('app.name')],
            'user'        => $user ? ['id' => hash('sha256', 'passkey|'.$user->uuid), 'name' => $user->email] : null,
            'algorithms'  => self::ALGORITHMS,
            'credentials' => $user ? $user->passkeys()->pluck('credential_id') : collect(),
        ];
    }

    /**
     * The account a device signs in to, once its answer is proven.
     *
     * @param  array{credential_id: string, client_data: string, authenticator_data: string, signature: string}  $data
     */
    public function owner(Session $session, array $data): User
    {
        $user = Passkey::query()->with('user')->where('credential_id', $data['credential_id'])->first()?->user
            ?? $this->fail('This device is not set up for sign-in. Use your password, then add the device in Settings.');
        $this->verify($user, $session, $data);

        return $user;
    }

    /**
     * @param  array{credential_id: string, public_key: string, client_data: string, authenticator_data: string, device_name?: string|null}  $data
     */
    public function register(User $user, Session $session, array $data): Passkey
    {
        $signCount = $this->check($session, 'webauthn.create', $data['client_data'], $data['authenticator_data']);
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode(WebPushCrypto::decode($data['public_key'])), 64, "\n")
            .'-----END PUBLIC KEY-----';
        $key = openssl_pkey_get_public($pem);

        if (! $key || ! in_array(openssl_pkey_get_details($key)['type'], [OPENSSL_KEYTYPE_EC, OPENSSL_KEYTYPE_RSA], true)) {
            $this->fail();
        }

        if (Passkey::query()->where('credential_id', $data['credential_id'])->exists()) {
            $this->fail('This device is already set up.');
        }

        return $user->passkeys()->create([
            'credential_id' => $data['credential_id'],
            'public_key'    => $pem,
            'sign_count'    => $signCount,
            'device_name'   => $data['device_name'] ?? null,
        ]);
    }

    /**
     * @param  array{credential_id: string, client_data: string, authenticator_data: string, signature: string}  $data
     */
    public function verify(User $user, Session $session, array $data): void
    {
        $signCount = $this->check($session, 'webauthn.get', $data['client_data'], $data['authenticator_data']);

        DB::transaction(function () use ($user, $data, $signCount): void {
            $passkey = $user->passkeys()->where('credential_id', $data['credential_id'])->lockForUpdate()->first() ?? $this->fail();
            $signed = WebPushCrypto::decode($data['authenticator_data']).hash('sha256', WebPushCrypto::decode($data['client_data']), true);

            if (openssl_verify($signed, WebPushCrypto::decode($data['signature']), $passkey->public_key, OPENSSL_ALGO_SHA256) !== 1) {
                $this->fail();
            }

            // A counter that does not move forward means a copied key. Phones that do not count send 0.
            if (($signCount > 0 || $passkey->sign_count > 0) && $signCount <= $passkey->sign_count) {
                $this->fail();
            }

            $passkey->update(['sign_count' => $signCount, 'last_used_at' => now()]);
        });
    }

    /**
     * Checks everything except the signature and returns the device's use counter.
     */
    private function check(Session $session, string $type, string $clientData, string $authenticatorData): int
    {
        // Used once, whether or not it succeeds.
        $challenge = $session->pull(self::CHALLENGE);
        $client = json_decode(WebPushCrypto::decode($clientData), true);
        $authenticator = WebPushCrypto::decode($authenticatorData);

        if (
            ! is_array($challenge)
            || $challenge['expires'] < now()->timestamp
            || ! is_array($client)
            || ($client['type'] ?? null) !== $type
            || ! hash_equals($challenge['value'], (string) ($client['challenge'] ?? ''))
            || ! in_array($client['origin'] ?? null, $this->origins(), true)
            || ($client['crossOrigin'] ?? false) === true
            || strlen($authenticator) < 37
            || ! hash_equals(hash('sha256', $this->siteId(), true), substr($authenticator, 0, 32))
        ) {
            $this->fail();
        }

        $flags = ord($authenticator[32]);

        if (! ($flags & self::USER_PRESENT) || ! ($flags & self::USER_VERIFIED)) {
            $this->fail();
        }

        return unpack('N', substr($authenticator, 33, 4))[1];
    }

    /**
     * The website, and the published Android app, which names itself by its certificate.
     *
     * @return list<string>
     */
    private function origins(): array
    {
        return [
            $this->origin(),
            ...array_map(
                fn (string $fingerprint): string => 'android:apk-key-hash:'.WebPushCrypto::encode((string) hex2bin(str_replace(':', '', $fingerprint))),
                config('mobile_app.android_fingerprints'),
            ),
        ];
    }

    private function origin(): string
    {
        $port = parse_url(config('app.url'), PHP_URL_PORT);

        return parse_url(config('app.url'), PHP_URL_SCHEME).'://'.$this->siteId().($port ? ":{$port}" : '');
    }

    private function fail(string $message = 'The fingerprint or face check did not work. Try again or use your password.'): never
    {
        throw ValidationException::withMessages(['passkey' => $message]);
    }
}
