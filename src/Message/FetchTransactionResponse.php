<?php

namespace Omnipay\Klix\Message;

/**
 * A purchase fetched from Klix. Only `paid` counts as successful.
 */
class FetchTransactionResponse extends AbstractResponse
{
    public function isSuccessful(): bool
    {
        return $this->getStatus() === 'paid';
    }

    public function isRedirect(): bool
    {
        return false;
    }

    /**
     * Klix error code of the last payment attempt, if any.
     */
    public function getPaymentErrorCode(): ?string
    {
        $error = $this->payload()['transaction_data']['attempts'][0]['error'] ?? null;

        if (!is_array($error)) {
            return null;
        }

        $code = $error['code'] ?? null;

        return is_string($code) && $code !== '' ? $code : null;
    }
}
