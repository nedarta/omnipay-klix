<?php

namespace Omnipay\Klix\Message;

use Omnipay\Klix\Exception\KlixApiException;

/**
 * Captures funds previously put on hold with `skipCapture`.
 *
 * @method CaptureResponse|ErrorResponse send()
 */
class CaptureRequest extends AbstractRequest
{
    /**
     * @return array{transactionReference: string, amount: int|null}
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
        ];
    }

    /**
     * @param array{transactionReference: string, amount: int|null} $data
     */
    public function sendData($data): CaptureResponse|ErrorResponse
    {
        try {
            $response = $this->getKlixClient()->capturePurchase($data['transactionReference'], $data['amount']);
        } catch (KlixApiException $exception) {
            return $this->response = $this->exceptionResponse($exception);
        }

        return $this->response = new CaptureResponse($this, $response);
    }
}
