<?php

namespace Omnipay\Klix\Message;

use Omnipay\Klix\Exception\KlixApiException;

/**
 * Refunds a paid purchase, in full or partially.
 *
 * Klix answers with a Payment object, or with the Purchase itself in status
 * `pending_refund` when the acquirer is slow; both are accepted.
 *
 * @method RefundResponse|ErrorResponse send()
 */
class RefundRequest extends AbstractRequest
{
    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        $this->requireParameter('brandId', 'brandId');
        $this->requireParameter('apiKey', 'apiKey');

        return [
            'transactionReference' => $this->requireParameter(
                'transactionReference',
                'transactionReference'
            ),
            'amount' => $this->getAmountInteger(),
            'clientName' => $this->stringParameter('clientName'),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function sendData($data): RefundResponse|ErrorResponse
    {
        $amount = is_int($data['amount'] ?? null) ? $data['amount'] : null;
        $clientName = is_string($data['clientName'] ?? null) ? $data['clientName'] : null;

        try {
            $response = $this->getKlixClient()->refundPurchase(
                (string) $data['transactionReference'],
                $amount,
                $clientName
            );
        } catch (KlixApiException $exception) {
            return $this->response = $this->exceptionResponse($exception);
        }

        return $this->response = new RefundResponse($this, $response);
    }

    public function setClientName(?string $value): self
    {
        return $this->setParameter('clientName', $value);
    }

    public function getClientName(): ?string
    {
        return $this->stringParameter('clientName');
    }
}
