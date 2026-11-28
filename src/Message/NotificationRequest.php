<?php

namespace Omnipay\Klix\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Exception\InvalidResponseException;
use Omnipay\Common\Message\NotificationInterface;

/**
 * Incoming `success_callback` or webhook delivery.
 *
 * The signature is checked over the raw request body before anything is
 * decoded. Both `$gateway->acceptNotification()->getTransactionStatus()` and
 * `$gateway->acceptNotification()->send()` work: the request implements
 * `NotificationInterface` itself and delegates to the response it builds.
 */
class NotificationRequest extends AbstractRequest implements NotificationInterface
{
    private ?NotificationResponse $notification = null;

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidRequestException When the body, signature or key is missing.
     * @throws InvalidResponseException When the signature does not verify or the JSON is invalid.
     */
    public function getData(): array
    {
        $body = $this->httpRequest->getContent();

        // Symfony documents `getContent()` as `string|resource`: a resource only
        // comes back when it is asked for, but a custom request may hand us a
        // stream, so read it rather than relying on that assumption.
        if (!is_string($body)) {
            $contents = stream_get_contents($body);
            $body = $contents === false ? '' : $contents;
        }

        if ($body === '') {
            throw new InvalidRequestException('The Klix notification body is empty');
        }

        $signature = $this->httpRequest->headers->get('X-Signature');

        if ($signature === null || $signature === '') {
            throw new InvalidRequestException('The X-Signature header is missing');
        }

        $publicKeys = $this->publicKeys();

        if ($publicKeys === []) {
            throw new InvalidRequestException(
                'The publicKey parameter is required (set webhookPublicKey for webhook deliveries)'
            );
        }

        if (!$this->verifySignature($body, $signature, $publicKeys)) {
            throw new InvalidResponseException('The Klix notification signature is invalid');
        }

        $data = json_decode($body, true);

        if (!is_array($data)) {
            throw new InvalidResponseException('The Klix notification body is not valid JSON');
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function sendData($data): NotificationResponse
    {
        return $this->response = new NotificationResponse($this, $data);
    }

    public function setPublicKey(?string $value): self
    {
        return $this->setParameter('publicKey', $value);
    }

    public function getPublicKey(): ?string
    {
        return $this->stringParameter('publicKey');
    }

    public function setWebhookPublicKey(?string $value): self
    {
        return $this->setParameter('webhookPublicKey', $value);
    }

    public function getWebhookPublicKey(): ?string
    {
        return $this->stringParameter('webhookPublicKey');
    }

    public function getNotification(): NotificationResponse
    {
        if ($this->notification === null) {
            $this->notification = new NotificationResponse($this, $this->getData());
            $this->response = $this->notification;
        }

        return $this->notification;
    }

    public function getTransactionReference(): ?string
    {
        return $this->getNotification()->getTransactionReference();
    }

    public function getTransactionStatus(): string
    {
        return $this->getNotification()->getTransactionStatus();
    }

    public function getMessage(): ?string
    {
        return $this->getNotification()->getMessage();
    }

    public function getEventType(): ?string
    {
        return $this->getNotification()->getEventType();
    }

    public function isRefund(): bool
    {
        return $this->getNotification()->isRefund();
    }

    public function isChargeback(): bool
    {
        return $this->getNotification()->isChargeback();
    }

    public function isChargebackReversed(): bool
    {
        return $this->getNotification()->isChargebackReversed();
    }

    public function isSuccessful(): bool
    {
        return $this->getNotification()->isSuccessful();
    }

    /**
     * The PEMs a delivery may be signed with: the webhook's own key, then the
     * company key used by `success_callback`. A delivery has to match only one.
     *
     * @return list<string>
     */
    private function publicKeys(): array
    {
        $keys = [];

        foreach ([$this->getWebhookPublicKey(), $this->getPublicKey()] as $key) {
            if ($key === null) {
                continue;
            }

            // A PEM copied from the JSON response or a config file often
            // contains literal backslash-n sequences instead of real newlines.
            $normalized = str_replace('\\n', "\n", trim($key));

            if ($normalized !== '' && !in_array($normalized, $keys, true)) {
                $keys[] = $normalized;
            }
        }

        return $keys;
    }

    /**
     * RSA PKCS#1 v1.5 over SHA-256 of the exact body bytes.
     *
     * Only `=== 1` passes: `openssl_verify()` also returns -1 on error, which a
     * truthy check would accept.
     *
     * @param list<string> $publicKeys
     */
    private function verifySignature(string $body, string $signature, array $publicKeys): bool
    {
        $decoded = base64_decode($signature);

        if ($decoded === false) {
            return false;
        }

        foreach ($publicKeys as $publicKey) {
            if (openssl_verify($body, $decoded, $publicKey, OPENSSL_ALGO_SHA256) === 1) {
                return true;
            }
        }

        return false;
    }
}
