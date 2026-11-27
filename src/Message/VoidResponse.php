<?php

namespace Omnipay\Klix\Message;

/**
 * Result of `void()`: successful once the purchase is `cancelled`.
 */
final class VoidResponse extends AbstractResponse
{
    public function isSuccessful(): bool
    {
        return $this->getStatus() === 'cancelled';
    }

    public function isRedirect(): bool
    {
        return false;
    }
}
