<?php

namespace Omnipay\Klix\Message;

/**
 * A refund accepted by Klix. `isPending()` is true while the acquirer has not
 * finished the refund (`status = pending_refund`).
 */
final class RefundResponse extends AbstractResponse
{
    public function isSuccessful(): bool
    {
        $status = $this->getStatus();

        if ($status === 'pending_refund') {
            return true;
        }

        if ($status !== null) {
            return false;
        }

        return $this->getTransactionReference() !== null;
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
}
