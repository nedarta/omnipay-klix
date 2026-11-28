<?php

namespace Omnipay\Klix;

use Omnipay\Common\AbstractGateway;
use Omnipay\Common\Message\RequestInterface;
use Omnipay\Klix\Client\KlixClientInterface;
use Omnipay\Klix\Message\CaptureRequest;
use Omnipay\Klix\Message\CompletePurchaseRequest;
use Omnipay\Klix\Message\FetchTransactionRequest;
use Omnipay\Klix\Message\NotificationRequest;
use Omnipay\Klix\Message\PurchaseRequest;
use Omnipay\Klix\Message\RefundRequest;
use Omnipay\Klix\Message\ReleaseRequest;
use Omnipay\Klix\Message\VoidRequest;

/**
 * Klix (by Citadele) hosted checkout gateway.
 *
 * Parameters:
 * - brandId   (required) Klix Brand ID
 * - apiKey    (required) Klix secret key, sent as a Bearer token
 * - publicKey (required for acceptNotification) PEM used to verify callbacks
 * - webhookPublicKey (optional) PEM of the webhook pointed at this endpoint
 * - testMode  stored for convention, does not change the endpoint
 * - endpoint  overrides the API base URL
 */
class Gateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'Klix';
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaultParameters(): array
    {
        return [
            'brandId' => '',
            'apiKey' => '',
            'publicKey' => '',
            'webhookPublicKey' => '',
            'testMode' => false,
            'endpoint' => KlixClientInterface::DEFAULT_BASE,
        ];
    }

    public function getBrandId(): ?string
    {
        return $this->stringParameter('brandId');
    }

    public function setBrandId(?string $value): self
    {
        return $this->setParameter('brandId', $value);
    }

    public function getApiKey(): ?string
    {
        return $this->stringParameter('apiKey');
    }

    public function setApiKey(?string $value): self
    {
        return $this->setParameter('apiKey', $value);
    }

    public function getPublicKey(): ?string
    {
        return $this->stringParameter('publicKey');
    }

    public function setPublicKey(?string $value): self
    {
        return $this->setParameter('publicKey', $value);
    }

    public function getWebhookPublicKey(): ?string
    {
        return $this->stringParameter('webhookPublicKey');
    }

    public function setWebhookPublicKey(?string $value): self
    {
        return $this->setParameter('webhookPublicKey', $value);
    }

    public function getEndpoint(): string
    {
        return $this->stringParameter('endpoint') ?? KlixClientInterface::DEFAULT_BASE;
    }

    public function setEndpoint(?string $value): self
    {
        return $this->setParameter('endpoint', $value);
    }

    /**
     * Inject an alternative transport (useful in tests and for custom clients).
     */
    public function setKlixClient(KlixClientInterface $client): self
    {
        return $this->setParameter('klixClient', $client);
    }

    public function getKlixClient(): ?KlixClientInterface
    {
        $client = $this->getParameter('klixClient');

        return $client instanceof KlixClientInterface ? $client : null;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function purchase(array $parameters = []): RequestInterface
    {
        return $this->createRequest(PurchaseRequest::class, $parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function completePurchase(array $parameters = []): RequestInterface
    {
        return $this->createRequest(CompletePurchaseRequest::class, $parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function fetchTransaction(array $parameters = []): RequestInterface
    {
        return $this->createRequest(FetchTransactionRequest::class, $parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function refund(array $parameters = []): RequestInterface
    {
        return $this->createRequest(RefundRequest::class, $parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function capture(array $parameters = []): RequestInterface
    {
        return $this->createRequest(CaptureRequest::class, $parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function void(array $parameters = []): RequestInterface
    {
        return $this->createRequest(VoidRequest::class, $parameters);
    }

    /**
     * Releases funds held by `skipCapture`.
     *
     * Omnipay's GatewayInterface/AbstractGateway has no `supportsRelease()`
     * capability method (unlike purchase, refund, capture and void), so this
     * operation is available but not advertised through a supports*() flag.
     *
     * @param array<string, mixed> $parameters
     */
    public function release(array $parameters = []): RequestInterface
    {
        return $this->createRequest(ReleaseRequest::class, $parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function acceptNotification(array $parameters = []): RequestInterface
    {
        return $this->createRequest(NotificationRequest::class, $parameters);
    }

    public function supportsPurchase(): bool
    {
        return true;
    }

    public function supportsCompletePurchase(): bool
    {
        return true;
    }

    public function supportsFetchTransaction(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    public function supportsCapture(): bool
    {
        return true;
    }

    public function supportsVoid(): bool
    {
        return true;
    }

    public function supportsAcceptNotification(): bool
    {
        return true;
    }

    private function stringParameter(string $parameter): ?string
    {
        $value = $this->getParameter($parameter);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
