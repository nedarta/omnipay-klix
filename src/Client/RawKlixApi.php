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
 * @internal
 */
final class RawKlixApi extends KlixApi
{
    public const DEFAULT_BASE = 'https://portal.klix.app/api/v1/';

    private string $secretKey;

    /**
     * @param array<string, mixed> $config Guzzle client options
     */
    public function __construct(string $brandId, string $apiKey, string $base = self::DEFAULT_BASE, array $config = [])
    {
        $this->secretKey = $apiKey;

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
        $headers = ['Accept' => 'application/json'];
        if ($this->secretKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->secretKey;
        }

        /** @var array<string, string> $optionHeaders */
        $optionHeaders = isset($options['headers']) && is_array($options['headers']) ? $options['headers'] : [];
        $options['headers'] = array_merge($headers, $optionHeaders);

        /** @var \GuzzleHttp\Client $client */
        $client = $this->client;

        try {
            $response = $client->request($method, $endpoint, $options);
        } catch (RequestException $exception) {
            throw $this->toException($exception->getResponse(), $exception);
        } catch (GuzzleException $exception) {
            throw $this->toException(null, $exception);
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
            throw new KlixApiException(
                'Klix returned a response that could not be decoded as JSON.',
                $response->getStatusCode(),
                'invalid_response'
            );
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    private function toException(?ResponseInterface $response, ?\Throwable $previous = null): KlixApiException
    {
        $statusCode = $response instanceof ResponseInterface ? $response->getStatusCode() : 0;
        $body = $response instanceof ResponseInterface ? (string) $response->getBody() : '';

        $decoded = $body !== '' ? json_decode($body, true) : null;
        $messages = [];
        $codes = [];
        $fieldErrors = [];

        if (is_array($decoded)) {
            if (isset($decoded['detail']) && is_string($decoded['detail']) && $decoded['detail'] !== '') {
                $messages[] = $decoded['detail'];
            }

            $this->collectErrors($decoded, '', $messages, $codes, $fieldErrors);
        }

        $messages = array_values(array_unique($messages));
        $codes = array_values(array_unique($codes));

        if ($messages === []) {
            $messages[] = $statusCode > 0
                ? sprintf('Klix API request failed with HTTP status %d.', $statusCode)
                : 'Could not connect to the Klix API.';
        }

        return new KlixApiException(
            implode(' ', $messages),
            $statusCode,
            $codes[0] ?? ($statusCode > 0 ? 'http_error' : 'connection_error'),
            $fieldErrors,
            $previous
        );
    }

    /**
     * Walks Klix's nested error document and flattens it into dotted field
     * paths (`purchase.products`), keeping every message and code.
     *
     * @param array<mixed> $node
     * @param list<string> $messages
     * @param list<string> $codes
     * @param array<string, list<array{message: string, code: string}>> $fieldErrors
     */
    private function collectErrors(
        array $node,
        string $prefix,
        array &$messages,
        array &$codes,
        array &$fieldErrors
    ): void {
        $message = isset($node['message']) && is_string($node['message']) ? $node['message'] : '';
        $code = isset($node['code']) && is_string($node['code']) ? $node['code'] : '';

        if ($message !== '' || $code !== '') {
            if ($message !== '') {
                $messages[] = $message;
            }
            if ($code !== '') {
                $codes[] = $code;
            }

            $field = $prefix === '' ? '__all__' : $prefix;
            $fieldErrors[$field][] = ['message' => $message, 'code' => $code];

            return;
        }

        foreach ($node as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            $field = is_int($key) ? $prefix : ($prefix === '' ? (string) $key : $prefix . '.' . $key);
            $this->collectErrors($value, $field, $messages, $codes, $fieldErrors);
        }
    }
}
