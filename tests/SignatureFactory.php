<?php

namespace Omnipay\Klix\Tests;

/**
 * Produces real RSA-SHA256 signatures for notification tests.
 *
 * The key pair is generated at runtime with a minimal OpenSSL config, so no
 * private key is committed.
 */
final class SignatureFactory
{
    /**
     * @var array{key: \OpenSSLAsymmetricKey, publicKey: string}|null
     */
    private static ?array $keyPair = null;

    /**
     * @param array<string, mixed> $payload
     * @return array{body: string, signature: string, publicKey: string}
     */
    public static function sign(array $payload): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);

        if (!is_string($body)) {
            throw new \RuntimeException('Could not encode the notification payload');
        }

        return self::signRaw($body);
    }

    /**
     * @return array{body: string, signature: string, publicKey: string}
     */
    public static function signRaw(string $body): array
    {
        $keyPair = self::keyPair();

        $signature = '';
        if (!openssl_sign($body, $signature, $keyPair['key'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign the notification payload');
        }

        return [
            'body' => $body,
            'signature' => base64_encode($signature),
            'publicKey' => $keyPair['publicKey'],
        ];
    }

    /**
     * @return array{key: \OpenSSLAsymmetricKey, publicKey: string}
     */
    private static function keyPair(): array
    {
        if (self::$keyPair !== null) {
            return self::$keyPair;
        }

        $key = openssl_pkey_new([
            'config' => __DIR__ . '/Mock/openssl.cnf',
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        if ($key === false) {
            throw new \RuntimeException('Could not generate an RSA test key');
        }

        $details = openssl_pkey_get_details($key);

        if (!is_array($details) || !isset($details['key']) || !is_string($details['key'])) {
            throw new \RuntimeException('Could not read the RSA test key');
        }

        self::$keyPair = ['key' => $key, 'publicKey' => $details['key']];

        return self::$keyPair;
    }
}
