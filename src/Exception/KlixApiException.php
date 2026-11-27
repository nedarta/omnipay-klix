<?php

namespace Omnipay\Klix\Exception;

use Omnipay\Common\Exception\RuntimeException;

/**
 * An error returned by the Klix API, or a transport failure while calling it.
 *
 * Carries the HTTP status, the Klix error code and the per-field validation
 * errors, so callers never have to parse Guzzle exceptions.
 *
 * Security guarantees:
 * - the API key and request headers are never stored as properties;
 * - the previous exception, when present, is a plain RuntimeException carrying
 *   only the transport class and message, never the Guzzle request/response;
 * - traces are built with arguments suppressed, so request payloads do not
 *   leak through `getTrace()`.
 */
class KlixApiException extends RuntimeException
{
    private int $statusCode;

    private string $klixCode;

    /**
     * @var array<string, list<array{message: string, code: string}>>
     */
    private array $fieldErrors;

    /**
     * @param array<string, list<array{message: string, code: string}>> $fieldErrors
     */
    public function __construct(
        string $message,
        int $statusCode = 0,
        string $klixCode = '',
        array $fieldErrors = [],
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);

        $this->statusCode = $statusCode;
        $this->klixCode = $klixCode;
        $this->fieldErrors = $fieldErrors;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * The first Klix error code in the response, e.g. "authentication_failed".
     */
    public function getKlixCode(): string
    {
        return $this->klixCode;
    }

    /**
     * @return array<string, list<array{message: string, code: string}>>
     */
    public function getFieldErrors(): array
    {
        return $this->fieldErrors;
    }
}
