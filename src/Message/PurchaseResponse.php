<?php

namespace Omnipay\Klix\Message;

use Omnipay\Common\Message\RedirectResponseInterface;

/**
 * Successful answer to `purchase()`: the customer must be sent to `checkout_url`.
 */
final class PurchaseResponse extends AbstractResponse implements RedirectResponseInterface
{
    public function isSuccessful(): bool
    {
        return false;
    }

    public function isRedirect(): bool
    {
        return $this->getRedirectUrl() !== null;
    }

    public function getRedirectUrl(): ?string
    {
        $url = $this->payload()['checkout_url'] ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function getRedirectMethod(): string
    {
        return 'GET';
    }

    /**
     * @return array<string, mixed>
     */
    public function getRedirectData(): array
    {
        return [];
    }
}
