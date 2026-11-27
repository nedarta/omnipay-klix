<?php

namespace Omnipay\Klix\Message;

/**
 * The customer has returned from Klix; the purchase is looked up to decide the
 * outcome. Same payload as `fetchTransaction()`, different intent.
 *
 * @method CompletePurchaseResponse|ErrorResponse send()
 */
class CompletePurchaseRequest extends FetchTransactionRequest
{
    protected function createResponse(array $data): FetchTransactionResponse
    {
        return new CompletePurchaseResponse($this, $data);
    }
}
