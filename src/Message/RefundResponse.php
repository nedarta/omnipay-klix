<?php

namespace Omnipay\Klix\Message;

/**
 * A refund accepted by Klix.
 *
 * Klix answers with a Payment object whose `status` is `success` (observed on
 * the sandbox; not part of the documented Payment schema), or with the Purchase
 * itself in status `pending_refund` when the acquirer is slow.
 */
final class RefundResponse extends AbstractResponse
{
    public function isSuccessful(): bool
    {
        $status = $this->getStatus();

        if ($status === 'pending_refund') {
            return true;
        }

        if ($this->isRefundPayment()) {
            return $status === null || in_array($status, ['success', 'succeeded', 'paid'], true);
        }

        return false;
    }

    public function isPending(): bool
    {
        $status = $this->getStatus();

        return $status === 'pending_refund' || $status === 'pending';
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
