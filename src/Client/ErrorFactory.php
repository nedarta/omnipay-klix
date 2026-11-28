<?php

namespace Omnipay\Klix\Client;

use Omnipay\Klix\Exception\KlixApiException;

/**
 * Turns Klix error bodies and transport failures into `KlixApiException`s.
 *
 * The caught exception itself is never retained: a PSR-18/Guzzle exception
 * keeps the HTTP request, and with it the Authorization header, reachable
 * through `getPrevious()`. Only its class name and message are copied into a
 * `RuntimeException`; trace arguments are suppressed while the exception is
 * built, because a trace could otherwise carry request payloads.
 *
 * @internal
 */
final class ErrorFactory
{
    /**
     * @param string $body The raw error body.
     */
    public static function forResponse(int $statusCode, string $body, ?\Throwable $exception = null): KlixApiException
    {
        $decoded = $body !== '' ? json_decode($body, true) : null;
        $messages = [];
        $codes = [];
        $fieldErrors = [];

        if (is_array($decoded)) {
            if (isset($decoded['detail']) && is_string($decoded['detail']) && $decoded['detail'] !== '') {
                $messages[] = $decoded['detail'];
            }

            self::collect($decoded, '', $messages, $codes, $fieldErrors);
        }

        $messages = array_values(array_unique($messages));
        $codes = array_values(array_unique($codes));

        if ($messages === []) {
            $messages[] = $statusCode > 0
                ? sprintf('Klix API request failed with HTTP status %d.', $statusCode)
                : 'Could not connect to the Klix API.';
        }

        return self::build(
            implode(' ', $messages),
            $statusCode,
            $codes[0] ?? ($statusCode > 0 ? 'http_error' : 'connection_error'),
            $fieldErrors,
            $exception
        );
    }

    public static function forTransport(\Throwable $exception): KlixApiException
    {
        return self::forResponse(0, '', $exception);
    }

    public static function forInvalidResponse(int $statusCode): KlixApiException
    {
        return self::build(
            'Klix returned a response that could not be decoded as JSON.',
            $statusCode,
            'invalid_response',
            [],
            null
        );
    }

    /**
     * @param array<string, list<array{message: string, code: string}>> $fieldErrors
     */
    private static function build(
        string $message,
        int $statusCode,
        string $klixCode,
        array $fieldErrors,
        ?\Throwable $exception
    ): KlixApiException {
        $restore = ini_set('zend.exception_ignore_args', '1');

        try {
            $previous = $exception !== null ? new \RuntimeException(self::describe($exception)) : null;

            return new KlixApiException($message, $statusCode, $klixCode, $fieldErrors, $previous);
        } finally {
            if (is_string($restore)) {
                ini_set('zend.exception_ignore_args', $restore);
            }
        }
    }

    private static function describe(\Throwable $exception): string
    {
        $message = $exception->getMessage();

        return get_class($exception) . ($message !== '' ? ': ' . $message : '');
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
    private static function collect(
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
            self::collect($value, $field, $messages, $codes, $fieldErrors);
        }
    }
}
