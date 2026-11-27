<?php

namespace Omnipay\Klix\Message;

use Omnipay\Common\Message\NotificationInterface;

/**
 * Verified, decoded Klix notification.
 */
final class NotificationResponse extends AbstractResponse implements NotificationInterface
{
    /**
     * Events that mean the money moved successfully.
     */
    private const COMPLETED_EVENTS = [
        'purchase.paid',
        'purchase.captured',
        'payment.refunded',
        'payment.chargeback_reversed',
    ];

    /**
     * Events that mean the attempt ended unsuccessfully.
     */
    private const FAILED_EVENTS = [
        'purchase.payment_failure',
        'purchase.cancelled',
        'purchase.refund_failure',
        'purchase.capture_failure',
        'purchase.release_failure',
        'payment.charged_back',
    ];

    public function isSuccessful(): bool
    {
        return $this->getTransactionStatus() === self::STATUS_COMPLETED;
    }

    public function isRedirect(): bool
    {
        return false;
    }

    public function getEventType(): ?string
    {
        $event = $this->payload()['event_type'] ?? null;

        return is_string($event) && $event !== '' ? $event : null;
    }

    public function getTransactionStatus(): string
    {
        $event = $this->getEventType();

        if ($event !== null) {
            if (in_array($event, self::COMPLETED_EVENTS, true)) {
                return self::STATUS_COMPLETED;
            }
            if (in_array($event, self::FAILED_EVENTS, true)) {
                return self::STATUS_FAILED;
            }
        }

        $status = $this->getStatus();

        if ($status === 'paid') {
            return self::STATUS_COMPLETED;
        }

        if ($status !== null && in_array($status, ['error', 'cancelled', 'expired'], true)) {
            return self::STATUS_FAILED;
        }

        return self::STATUS_PENDING;
    }

    /**
     * For a refund Payment the useful reference is the purchase it belongs to.
     */
    public function getTransactionReference(): ?string
    {
        $relatedId = $this->payload()['related_to']['id'] ?? null;

        if (is_string($relatedId) && $relatedId !== '') {
            return $relatedId;
        }

        return parent::getTransactionReference();
    }
}
