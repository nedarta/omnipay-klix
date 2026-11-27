<?php

namespace Omnipay\Klix\Message;

/**
 * Result of `release()`: `released` on success, `pending_release` while waiting.
 */
final class ReleaseResponse extends AbstractResponse
{
    public function isSuccessful(): bool
    {
        return $this->getStatus() === 'released';
    }

    public function isPending(): bool
    {
        return $this->getStatus() === 'pending_release';
    }

    public function isRedirect(): bool
    {
        return false;
    }
}
