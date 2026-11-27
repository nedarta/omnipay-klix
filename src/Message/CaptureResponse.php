<?php

namespace Omnipay\Klix\Message;

/**
 * Result of `capture()`: `paid` on success, `pending_capture` while waiting.
 */
final class CaptureResponse extends AbstractResponse
{
    public function isSuccessful(): bool
    {
        return $this->getStatus() === 'paid';
    }

    public function isPending(): bool
    {
        return $this->getStatus() === 'pending_capture';
    }

    public function isRedirect(): bool
    {
        return false;
    }
}
