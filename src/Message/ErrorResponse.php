<?php

namespace Omnipay\Klix\Message;

/**
 * Returned when Klix (or the transport) rejects a request.
 */
final class ErrorResponse extends AbstractResponse
{
    public function isSuccessful(): bool
    {
        return false;
    }

    public function isRedirect(): bool
    {
        return false;
    }

    public function getCode(): ?string
    {
        $code = $this->payload()['code'] ?? null;

        return is_string($code) && $code !== '' ? $code : null;
    }

    public function getStatusCode(): int
    {
        $status = $this->payload()['status_code'] ?? 0;

        return is_int($status) ? $status : 0;
    }

    /**
     * @return array<string, list<array{message: string, code: string}>>
     */
    public function getFieldErrors(): array
    {
        $errors = $this->payload()['field_errors'] ?? [];

        /** @var array<string, list<array{message: string, code: string}>> $errors */
        return is_array($errors) ? $errors : [];
    }
}
