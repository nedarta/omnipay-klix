<?php

namespace Omnipay\Klix\Client;

use Omnipay\Common\Http\ClientInterface;
use Omnipay\Klix\Exception\KlixApiException;

/**
 * `KlixClientInterface` over Omnipay's HTTP client.
 *
 * Transport comes from the gateway's `$httpClient`, so a PSR-18 client or a
 * mock passed to Omnipay is honoured. Payloads stay plain arrays and responses
 * are returned decoded, so no SDK model can lose fields.
 */
final class HttpClient implements KlixClientInterface
{
    public function __construct(
        private ClientInterface $httpClient,
        private string $apiKey,
        private string $base = KlixClientInterface::DEFAULT_BASE
    ) {
    }

    public function createPurchase(array $payload): array
    {
        return $this->send('POST', 'purchases/', $payload);
    }

    public function getPurchase(string $purchaseId): array
    {
        return $this->send('GET', 'purchases/' . rawurlencode($purchaseId) . '/');
    }

    public function refundPurchase(string $purchaseId, ?int $amount = null, ?string $clientName = null): array
    {
        $body = [];

        if ($amount !== null) {
            $body['amount'] = $amount;
        }
        if ($clientName !== null && $clientName !== '') {
            $body['client_name'] = $clientName;
        }

        return $this->send('POST', 'purchases/' . rawurlencode($purchaseId) . '/refund/', $body);
    }

    public function capturePurchase(string $purchaseId, ?int $amount = null): array
    {
        return $this->send(
            'POST',
            'purchases/' . rawurlencode($purchaseId) . '/capture/',
            $amount !== null ? ['amount' => $amount] : []
        );
    }

    public function releasePurchase(string $purchaseId): array
    {
        return $this->send('POST', 'purchases/' . rawurlencode($purchaseId) . '/release/');
    }

    public function cancelPurchase(string $purchaseId): array
    {
        return $this->send('POST', 'purchases/' . rawurlencode($purchaseId) . '/cancel/');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     *
     * @throws KlixApiException
     */
    private function send(string $method, string $path, array $payload = []): array
    {
        $headers = ['Accept' => 'application/json'];
        $body = null;

        if ($this->apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }

        if ($payload !== []) {
            $encoded = json_encode($payload);

            if (!is_string($encoded)) {
                throw new \InvalidArgumentException('The Klix request body could not be encoded as JSON');
            }

            $headers['Content-Type'] = 'application/json';
            $body = $encoded;
        }

        try {
            $response = $this->httpClient->request($method, $this->url($path), $headers, $body);
        } catch (\Throwable $exception) {
            // Any client failure is reported as a Klix transport error. The
            // exception is not retained: Omnipay's own wrappers carry the PSR-7
            // request, and therefore the Authorization header.
            throw ErrorFactory::forTransport($exception);
        }

        $statusCode = $response->getStatusCode();
        $contents = (string) $response->getBody();

        if ($statusCode >= 400) {
            throw ErrorFactory::forResponse($statusCode, $contents);
        }

        if ($contents === '') {
            return [];
        }

        $data = json_decode($contents, true);

        if (!is_array($data)) {
            throw ErrorFactory::forInvalidResponse($statusCode);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    private function url(string $path): string
    {
        return rtrim($this->base, '/') . '/' . ltrim($path, '/');
    }
}
