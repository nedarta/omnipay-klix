<?php

namespace Omnipay\Klix\Client;

use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Klix\KlixApi;
use Omnipay\Klix\Exception\KlixApiException;
use Psr\Http\Message\ResponseInterface;

/**
 * Reuses the Klix SDK's transport (base URI, Bearer auth, Guzzle client) but
 * returns the decoded JSON as-is instead of mapping it into the SDK models.
 *
 * This is a deliberate, narrow widening of `KlixApi::request()`, which is
 * protected. Nothing else from the SDK is used, so SDK model defects cannot
 * affect the gateway.
 *
 * Optional: only `KlixSdkClient` needs the SDK. The gateway's default client is
 * {@see HttpClient}.
 *
 * @internal
 */
final class RawKlixApi extends KlixApi
{
    public const DEFAULT_BASE = KlixClientInterface::DEFAULT_BASE;

    /**
     * @param array<string, mixed> $config Guzzle client options
     */
    public function __construct(string $brandId, string $apiKey, string $base = self::DEFAULT_BASE, array $config = [])
    {
        // The credentials live in the Guzzle client defaults, never in the
        // per-request options: exception traces include method arguments, and
        // the API key must not appear there.
        $headers = ['Accept' => 'application/json'];
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        $configHeaders = isset($config['headers']) && is_array($config['headers']) ? $config['headers'] : [];
        $config['headers'] = array_merge($headers, $configHeaders);

        parent::__construct($brandId, $apiKey, $base, $config);
    }

    /**
     * @param array<string, mixed> $options Guzzle request options
     * @return array<string, mixed>
     *
     * @throws KlixApiException
     */
    public function send(string $method, string $endpoint, array $options = []): array
    {
        /** @var array<string, string> $optionHeaders */
        $optionHeaders = isset($options['headers']) && is_array($options['headers']) ? $options['headers'] : [];
        $options['headers'] = array_merge(['Accept' => 'application/json'], $optionHeaders);

        /** @var \GuzzleHttp\Client $client */
        $client = $this->client;

        try {
            $response = $client->request($method, $endpoint, $options);
        } catch (RequestException $exception) {
            $response = $exception->getResponse();

            throw ErrorFactory::forResponse(
                $response instanceof ResponseInterface ? $response->getStatusCode() : 0,
                $response instanceof ResponseInterface ? (string) $response->getBody() : '',
                $exception
            );
        } catch (GuzzleException $exception) {
            throw ErrorFactory::forTransport($exception);
        }

        return $this->decode($response);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws KlixApiException
     */
    private function decode(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();

        if ($body === '') {
            return [];
        }

        $data = json_decode($body, true);

        if (!is_array($data)) {
            throw ErrorFactory::forInvalidResponse($response->getStatusCode());
        }

        /** @var array<string, mixed> $data */
        return $data;
    }
}
