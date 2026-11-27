<?php

namespace Omnipay\Klix\Message;

use Omnipay\Klix\Exception\KlixApiException;

/**
 * Releases funds held after a `skipCapture` authorization, without taking the
 * payment.
 *
 * @method ReleaseResponse|ErrorResponse send()
 */
class ReleaseRequest extends AbstractRequest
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
    public function sendData($data): ReleaseResponse|ErrorResponse
    {
        try {
            $response = $this->getKlixClient()->releasePurchase($data['transactionReference']);
        } catch (KlixApiException $exception) {
            return $this->response = $this->exceptionResponse($exception);
        }

        return $this->response = new ReleaseResponse($this, $response);
    }
}
