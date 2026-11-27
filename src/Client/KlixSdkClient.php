<?php

namespace Omnipay\Klix\Client;

/**
 * `KlixClientInterface` backed by the official Klix SDK.
 *
 * The SDK supplies the base URI, the Bearer authentication and the Guzzle
 * client; all payloads stay plain arrays.
 */
final class KlixSdkClient implements KlixClientInterface
{
    private const DEFAULT_TIMEOUT = 30.0;

    private const DEFAULT_CONNECT_TIMEOUT = 10.0;

    private RawKlixApi $api;

    /**
     * @param array<string, mixed> $options Extra Guzzle options (timeouts, proxy, ...)
     */
    public function __construct(
        string $brandId,
        string $apiKey,
        string $endpoint = RawKlixApi::DEFAULT_BASE,
        array $options = []
    ) {
        $this->api = new RawKlixApi($brandId, $apiKey, $endpoint, $options + [
            'timeout' => self::DEFAULT_TIMEOUT,
            'connect_timeout' => self::DEFAULT_CONNECT_TIMEOUT,
        ]);
    }

    public function createPurchase(array $payload): array
    {
        return $this->api->send('POST', 'purchases/', ['json' => $payload]);
    }

    public function getPurchase(string $purchaseId): array
    {
        return $this->api->send('GET', 'purchases/' . rawurlencode($purchaseId) . '/');
    }

    public function refundPurchase(string $purchaseId, ?int $amount = null, ?string $clientName = null): array
    {
        $options = [];
        $body = [];

        if ($amount !== null) {
            $body['amount'] = $amount;
        }
        if ($clientName !== null && $clientName !== '') {
            $body['client_name'] = $clientName;
        }
        if ($body !== []) {
            $options['json'] = $body;
        }

        return $this->api->send('POST', 'purchases/' . rawurlencode($purchaseId) . '/refund/', $options);
    }

    public function capturePurchase(string $purchaseId, ?int $amount = null): array
    {
        $options = [];
        if ($amount !== null) {
            $options['json'] = ['amount' => $amount];
        }

        return $this->api->send('POST', 'purchases/' . rawurlencode($purchaseId) . '/capture/', $options);
    }

    public function releasePurchase(string $purchaseId): array
    {
        return $this->api->send('POST', 'purchases/' . rawurlencode($purchaseId) . '/release/');
    }

    public function cancelPurchase(string $purchaseId): array
    {
        return $this->api->send('POST', 'purchases/' . rawurlencode($purchaseId) . '/cancel/');
    }
}
