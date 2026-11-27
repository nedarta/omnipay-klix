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

            throw $this->toException(
                $response instanceof ResponseInterface ? $response->getStatusCode() : 0,
                $response instanceof ResponseInterface ? (string) $response->getBody() : '',
                $this->describe($exception)
            );
        } catch (GuzzleException $exception) {
            throw $this->toException(0, '', $this->describe($exception));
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
            throw $this->buildException(
                'Klix returned a response that could not be decoded as JSON.',
                $response->getStatusCode(),
                'invalid_response',
                [],
                null
            );
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    private function toException(int $statusCode, string $body, ?string $transportDescription): KlixApiException
    {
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

        return $this->buildException(
            implode(' ', $messages),
            $statusCode,
            $codes[0] ?? ($statusCode > 0 ? 'http_error' : 'connection_error'),
            $fieldErrors,
            $transportDescription
        );
    }

    /**
     * A short, header-free description of the transport failure. The Guzzle
     * exception itself is never retained: it would keep the HTTP request (and
     * its Authorization header) reachable through `getPrevious()`.
     */
    private function describe(GuzzleException $exception): string
    {
        $message = $exception->getMessage();

        return get_class($exception) . ($message !== '' ? ': ' . $message : '');
    }

    /**
     * Builds the exception with trace arguments suppressed.
     *
     * Exception traces normally include every frame's arguments; request
     * payloads (customer data) and connection details could otherwise leak
     * through `getTrace()` when `zend.exception_ignore_args` is disabled. The
     * setting is restored immediately after construction.
     *
     * @param array<string, list<array{message: string, code: string}>> $fieldErrors
     */
    private function buildException(
        string $message,
        int $statusCode,
        string $klixCode,
        array $fieldErrors,
        ?string $transportDescription
    ): KlixApiException {
        $restore = ini_set('zend.exception_ignore_args', '1');

        try {
            $previous = $transportDescription !== null ? new \RuntimeException($transportDescription) : null;

            return new KlixApiException($message, $statusCode, $klixCode, $fieldErrors, $previous);
        } finally {
            if (is_string($restore)) {
                ini_set('zend.exception_ignore_args', $restore);
            }
        }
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
