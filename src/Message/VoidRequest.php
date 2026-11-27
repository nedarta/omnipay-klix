<?php

namespace Omnipay\Klix\Message;

use Omnipay\Klix\Exception\KlixApiException;

/**
 * Cancels a purchase that has not been paid yet (Omnipay `void()`).
 *
 * This is Klix `cancel/`, not `release/`: it prevents payment rather than
 * releasing funds that were already put on hold.
 *
 * @method VoidResponse|ErrorResponse send()
 */
class VoidRequest extends AbstractRequest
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
    public function sendData($data): VoidResponse|ErrorResponse
    {
        try {
            $response = $this->getKlixClient()->cancelPurchase($data['transactionReference']);
        } catch (KlixApiException $exception) {
            return $this->response = $this->exceptionResponse($exception);
        }

        return $this->response = new VoidResponse($this, $response);
    }
}
