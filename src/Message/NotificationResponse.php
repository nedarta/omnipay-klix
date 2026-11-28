<?php

namespace Omnipay\Klix\Message;

use Omnipay\Common\Message\NotificationInterface;

/**
 * Verified, decoded Klix notification.
 *
 * `STATUS_COMPLETED` means money was received, nothing else: only
 * `purchase.paid` and `purchase.captured` map to it. Refund and chargeback
 * events are reversals, not payments, so they are reported as `STATUS_PENDING`
 * to ensure no one fulfils an order on them; branch on {@see getEventType()}
 * for those (`payment.refunded`, `payment.charged_back`,
 * `payment.chargeback_reversed`).
 */
final class NotificationResponse extends AbstractResponse implements NotificationInterface
{
    /**
     * Events that mean money was received.
     */
    private const COMPLETED_EVENTS = [
        'purchase.paid',
        'purchase.captured',
    ];

    /**
     * Events that mean the payment attempt ended unsuccessfully.
     */
    private const FAILED_EVENTS = [
        'purchase.payment_failure',
        'purchase.cancelled',
        'purchase.refund_failure',
        'purchase.capture_failure',
        'purchase.release_failure',
    ];

    /**
     * Reversal events: final, but not a payment. Reported as pending so no
     * fulfilment path can mistake them for a new payment.
     */
    private const REVERSAL_EVENTS = [
        'payment.refunded',
        'payment.charged_back',
        'payment.chargeback_reversed',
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

    /**
     * A `payment.refunded` event: money was returned after a payment.
     */
    public function isRefund(): bool
    {
        return $this->getEventType() === 'payment.refunded';
    }

    /**
     * A `payment.charged_back` event: the acquirer reversed a paid purchase.
     */
    public function isChargeback(): bool
    {
        return $this->getEventType() === 'payment.charged_back';
    }

    /**
     * A `payment.chargeback_reversed` event: a chargeback was won back.
     */
    public function isChargebackReversed(): bool
    {
        return $this->getEventType() === 'payment.chargeback_reversed';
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
            if (in_array($event, self::REVERSAL_EVENTS, true)) {
                return self::STATUS_PENDING;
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
