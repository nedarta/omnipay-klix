<?php

namespace Omnipay\Klix\Message;

use Omnipay\Common\Message\AbstractResponse as CommonAbstractResponse;

abstract class AbstractResponse extends CommonAbstractResponse
{
    /**
     * Statuses after which the purchase can no longer be paid successfully.
     */
    private const CANCELLED_STATUSES = ['cancelled', 'expired'];

    /**
     * Statuses that represent a failed attempt (declined, errored), which is
     * not the same as a cancellation.
     */
    private const FAILED_STATUSES = ['error'];

    /**
     * Statuses that are neither final nor successful: the caller should wait
     * for a notification or poll again.
     */
    private const PENDING_STATUSES = [
        'created',
        'sent',
        'viewed',
        'hold',
        'preauthorized',
        'pending_execute',
        'pending_charge',
        'pending_capture',
        'pending_release',
        'pending_refund',
        'overdue',
    ];

    public function getStatus(): ?string
    {
        $status = $this->payload()['status'] ?? null;

        return is_string($status) && $status !== '' ? $status : null;
    }

    public function getTransactionReference(): ?string
    {
        $id = $this->payload()['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * The merchant order id sent as `transactionId`, which Klix echoes back as
     * `reference`. Useful to cross-check the returned purchase against the order.
     */
    public function getTransactionId(): ?string
    {
        $reference = $this->payload()['reference'] ?? null;

        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    public function getCode(): ?string
    {
        return $this->getStatus();
    }

    public function getMessage(): ?string
    {
        $data = $this->payload();

        if (isset($data['message']) && is_string($data['message'])) {
            return $data['message'];
        }

        $error = $this->lastAttemptError();
        if ($error !== null) {
            $message = $error['message'] ?? null;
            if (is_string($message) && $message !== '') {
                return $message;
            }

            $code = $error['code'] ?? null;
            if (is_string($code) && $code !== '') {
                return $code;
            }
        }

        $status = $this->getStatus();

        return $status !== null ? 'Klix purchase status: ' . $status : null;
    }

    public function isPending(): bool
    {
        $status = $this->getStatus();

        return $status !== null && in_array($status, self::PENDING_STATUSES, true);
    }

    public function isCancelled(): bool
    {
        $status = $this->getStatus();

        return $status !== null && in_array($status, self::CANCELLED_STATUSES, true);
    }

    /**
     * The purchase ended in a failed attempt (Klix `error`).
     *
     * Omnipay's ResponseInterface has no `isFailed()`; like `isPending()`, this
     * is a gateway-specific accessor.
     */
    public function isFailed(): bool
    {
        $status = $this->getStatus();

        return $status !== null && in_array($status, self::FAILED_STATUSES, true);
    }

    public function getAmountInteger(): ?int
    {
        $data = $this->payload();

        $candidates = [
            $data['purchase']['total'] ?? null,
            $data['payment']['amount'] ?? null,
            $data['amount'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_int($candidate)) {
                return $candidate;
            }
            if (is_string($candidate) && ctype_digit($candidate)) {
                return (int) $candidate;
            }
        }

        return null;
    }

    public function getCurrency(): ?string
    {
        $data = $this->payload();

        foreach ([$data['purchase']['currency'] ?? null, $data['payment']['currency'] ?? null, $data['currency'] ?? null] as $currency) {
            if (is_string($currency) && $currency !== '') {
                return $currency;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(): array
    {
        return is_array($this->data) ? $this->data : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lastAttemptError(): ?array
    {
        $attempts = $this->payload()['transaction_data']['attempts'] ?? null;

        if (!is_array($attempts) || !isset($attempts[0]) || !is_array($attempts[0])) {
            return null;
        }

        $error = $attempts[0]['error'] ?? null;

        return is_array($error) ? $error : null;
    }
}
