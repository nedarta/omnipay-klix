<?php

namespace Omnipay\Klix\Message;

use Omnipay\Klix\Exception\KlixApiException;

/**
 * Retrieves a purchase by its Klix id.
 *
 * @method FetchTransactionResponse|ErrorResponse send()
 */
class FetchTransactionRequest extends AbstractRequest
{
    /**
     * @return array{transactionReference: string}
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
        ];
    }

    /**
     * @param array{transactionReference: string} $data
     */
    public function sendData($data): FetchTransactionResponse|ErrorResponse
    {
        try {
            $response = $this->getKlixClient()->getPurchase($data['transactionReference']);
        } catch (KlixApiException $exception) {
            return $this->response = $this->exceptionResponse($exception);
        }

        return $this->response = $this->createResponse($response);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function createResponse(array $data): FetchTransactionResponse
    {
        return new FetchTransactionResponse($this, $data);
    }
}
