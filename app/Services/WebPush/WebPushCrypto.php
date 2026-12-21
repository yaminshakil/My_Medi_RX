<?php

namespace App\Services\WebPush;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The cryptography of browser push: message encryption (RFC 8291, aes128gcm)
 * and the signed header that identifies this server (VAPID, RFC 8292).
 */
class WebPushCrypto
{
    /** DER header in front of a raw P-256 public point. */
    private const PUBLIC_KEY_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private const RECORD_SIZE = 4096;

    /**
     * @return array{public: string, private: string} The raw public point and the private key as PEM, both base64url.
     */
    public static function createKeys(): array
    {
        $key = self::newKey();

        if (! openssl_pkey_export($key, $pem, null, self::options())) {
            throw new RuntimeException('Unable to export the push key.');
        }

        return ['public' => self::encode(self::publicPoint($key)), 'private' => self::encode($pem)];
    }

    public static function encrypt(string $message, string $browserKey, string $authSecret): string
    {
        return self::encryptWith($message, self::decode($browserKey), self::decode($authSecret), self::newKey(), random_bytes(16));
    }

    public static function encryptWith(string $message, string $browserPoint, string $authSecret, OpenSSLAsymmetricKey $serverKey, string $salt): string
    {
        $shared = openssl_pkey_derive(self::publicKey($browserPoint), $serverKey, 32);

        if ($shared === false) {
            throw new RuntimeException('Unable to agree on a push encryption key.');
        }

        $serverPoint = self::publicPoint($serverKey);
        // Leading zero bytes may be dropped from the shared secret.
        $shared = str_pad($shared, 32, "\0", STR_PAD_LEFT);
        $secret = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$browserPoint.$serverPoint, $authSecret);
        $contentKey = hash_hkdf('sha256', $secret, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $secret, 12, "Content-Encoding: nonce\0", $salt);
        $encrypted = openssl_encrypt($message."\2", 'aes-128-gcm', $contentKey, OPENSSL_RAW_DATA, $nonce, $tag);

        if ($encrypted === false) {
            throw new RuntimeException('Unable to encrypt the push message.');
        }

        return $salt.pack('N', self::RECORD_SIZE).chr(strlen($serverPoint)).$serverPoint.$encrypted.$tag;
    }

    public static function authorization(string $endpoint, string $subject, string $publicKey, string $privateKey): string
    {
        $origin = parse_url($endpoint, PHP_URL_SCHEME).'://'.parse_url($endpoint, PHP_URL_HOST);
        $token = self::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.self::encode(json_encode([
            'aud' => $origin,
            'exp' => time() + 12 * 3600,
            'sub' => $subject,
        ], JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($token, $signature, self::decode($privateKey), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign the push request.');
        }

        return 'vapid t='.$token.'.'.self::encode(self::rawSignature($signature)).', k='.$publicKey;
    }

    public static function publicKey(string $point): OpenSSLAsymmetricKey
    {
        $key = strlen($point) === 65 && $point[0] === "\4"
            ? openssl_pkey_get_public(
                "-----BEGIN PUBLIC KEY-----\n"
                .chunk_split(base64_encode(hex2bin(self::PUBLIC_KEY_PREFIX).$point), 64, "\n")
                .'-----END PUBLIC KEY-----'
            )
            : false;

        return $key ?: throw new RuntimeException('Invalid push key.');
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }

    private static function newKey(): OpenSSLAsymmetricKey
    {
        return openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, ...self::options()])
            ?: throw new RuntimeException('Unable to create a push key: '.openssl_error_string());
    }

    /**
     * PHP on Windows only finds its OpenSSL settings when told where they are.
     *
     * @return array<string, string>
     */
    private static function options(): array
    {
        $config = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';

        return PHP_OS_FAMILY === 'Windows' && is_file($config) ? ['config' => $config] : [];
    }

    private static function publicPoint(OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key)['ec'];

        return "\4".str_pad($details['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['y'], 32, "\0", STR_PAD_LEFT);
    }

    /**
     * OpenSSL signs in DER; tokens need the two 32-byte numbers side by side.
     */
    private static function rawSignature(string $der): string
    {
        $offset = 2;
        $raw = '';

        for ($part = 0; $part < 2; $part++) {
            $length = ord($der[$offset + 1]);
            $raw .= str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }
}
