<?php

namespace Omnipay\Klix\Message;

/**
 * A refund accepted by Klix.
 *
 * Klix answers with a Payment object whose `status` is `success` (observed on
 * the sandbox; not part of the documented Payment schema), or with the Purchase
 * itself in status `pending_refund` when the acquirer is slow.
 *
 * Two questions must be answered separately:
 *
 * - was the refund request accepted? ({@see isSuccessful()})
 * - has the money actually moved? ({@see isSettled()})
 *
 * A `pending` or `pending_refund` refund is accepted but not settled. Callers
 * that fulfil on `isSuccessful()` alone are treating acceptance as completion,
 * so code that needs settlement must check {@see isSettled()}.
 */
final class RefundResponse extends AbstractResponse
{
    /**
     * Payment statuses that mean the refund finished successfully.
     */
    private const SETTLED_PAYMENT_STATUSES = ['success', 'succeeded', 'paid'];

    /**
     * Payment statuses that mean Klix accepted the refund but it is not final.
     */
    private const PENDING_PAYMENT_STATUSES = ['pending'];

    public function isSuccessful(): bool
    {
        $status = $this->getStatus();

        if ($this->isRefundPayment()) {
            return $status === null
                || in_array($status, self::SETTLED_PAYMENT_STATUSES, true)
                || in_array($status, self::PENDING_PAYMENT_STATUSES, true);
        }

        // The Purchase body: pending_refund is accepted, refunded is settled.
        return $status === 'pending_refund' || $status === 'refunded';
    }

    public function isPending(): bool
    {
        $status = $this->getStatus();

        return $status === 'pending_refund' || $status === 'pending';
    }

    /**
     * True only when Klix reports the refund as finished (`success`,
     * `succeeded`, `paid`, or a Purchase in `refunded`).
     *
     * A `pending_refund`/`pending` refund, or a Payment without a status, is
     * accepted but not settled.
     */
    public function isSettled(): bool
    {
        $status = $this->getStatus();

        if ($this->isRefundPayment()) {
            return $status !== null && in_array($status, self::SETTLED_PAYMENT_STATUSES, true);
        }

        return $status === 'refunded';
    }

    public function isRedirect(): bool
    {
        return false;
    }

    /**
     * The id of the refund Payment (or of the purchase while the refund is
     * still `pending_refund`).
     */
    public function getRefundId(): ?string
    {
        return $this->getTransactionReference();
    }

    private function isRefundPayment(): bool
    {
        $payment = $this->payload()['payment'] ?? null;

        return is_array($payment) && ($payment['payment_type'] ?? null) === 'refund';
    }
}
