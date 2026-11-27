<?php

namespace Omnipay\Klix\Tests\Message;

use Omnipay\Klix\Exception\KlixApiException;
use Omnipay\Klix\Gateway;
use Omnipay\Klix\Message\ErrorResponse;
use Omnipay\Klix\Message\RefundResponse;
use Omnipay\Klix\Tests\Mock\MockKlixClient;
use Omnipay\Klix\Tests\TestCase;

final class RefundRequestTest extends TestCase
{
    public function testItRefundsFullyWithoutAmountOrClientName(): void
    {
        $client = new MockKlixClient();
        $client->refundResponse = [
            'id' => '99999999-8888-7777-6666-555555555555',
            'payment' => ['amount' => 100, 'currency' => 'EUR', 'payment_type' => 'refund'],
            'related_to' => ['type' => 'purchase', 'id' => '0f8fad5b-d9cb-469f-a165-70867728950e'],
        ];

        $response = $this->gateway($client)->refund([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertInstanceOf(RefundResponse::class, $response);
        self::assertTrue($response->isSuccessful());
        self::assertSame('99999999-8888-7777-6666-555555555555', $response->getRefundId());
        self::assertSame(100, $response->getAmountInteger());
        self::assertSame([[
            'method' => 'refundPurchase',
            'arguments' => ['0f8fad5b-d9cb-469f-a165-70867728950e', null, null],
        ]], $client->calls);
    }

    public function testItSendsPartialAmountsAndClientName(): void
    {
        $client = new MockKlixClient();
        $client->refundResponse = ['id' => 'refund-id'];

        $this->gateway($client)->refund([
            'transactionReference' => 'purchase-id',
            'amount' => '2.50',
            'clientName' => 'Janis Kalnins',
        ])->send();

        self::assertSame([[
            'method' => 'refundPurchase',
            'arguments' => ['purchase-id', 250, 'Janis Kalnins'],
        ]], $client->calls);
    }

    public function testARefundPaymentWhoseStatusIsSuccessIsSuccessful(): void
    {
        $client = new MockKlixClient();
        $client->refundResponse = [
            'id' => 'refund-id',
            'status' => 'success',
            'payment' => ['amount' => 100, 'currency' => 'EUR', 'payment_type' => 'refund'],
            'related_to' => ['type' => 'purchase', 'id' => 'purchase-id'],
        ];

        $response = $this->gateway($client)->refund([
            'transactionReference' => 'purchase-id',
        ])->send();

        self::assertTrue($response->isSuccessful());
        self::assertFalse($response->isPending());
        self::assertSame('refund-id', $response->getRefundId());
    }

    public function testTheObservedRefundPaymentIsSuccessful(): void
    {
        $client = new MockKlixClient();
        $client->refundResponse = $this->fixture('refund-payment.json');

        $response = $this->gateway($client)->refund([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertInstanceOf(RefundResponse::class, $response);
        self::assertTrue($response->isSuccessful());
        self::assertFalse($response->isPending());
        self::assertSame('success', $response->getStatus());
        self::assertSame('99999999-8888-7777-6666-555555555555', $response->getRefundId());
        self::assertSame(50, $response->getAmountInteger());
    }

    public function testAPendingRefundIsAcceptedButPending(): void
    {
        $client = new MockKlixClient();
        $client->refundResponse = [
            'id' => 'purchase-id',
            'status' => 'pending_refund',
        ];

        $response = $this->gateway($client)->refund([
            'transactionReference' => 'purchase-id',
        ])->send();

        self::assertTrue($response->isSuccessful());
        self::assertTrue($response->isPending());
        self::assertSame('pending_refund', $response->getStatus());
    }

    public function testARefusedRefundBecomesAnErrorResponse(): void
    {
        $client = new MockKlixClient();
        $client->exception = new KlixApiException('Refund is not available.', 400, 'purchase_refund_error');

        $response = $this->gateway($client)->refund([
            'transactionReference' => 'purchase-id',
        ])->send();

        self::assertInstanceOf(ErrorResponse::class, $response);
        self::assertFalse($response->isSuccessful());
        self::assertSame('purchase_refund_error', $response->getCode());
    }

    private function gateway(MockKlixClient $client): Gateway
    {
        $gateway = new Gateway();
        $gateway->initialize([
            'brandId' => 'brand-1',
            'apiKey' => 'secret',
            'klixClient' => $client,
        ]);

        return $gateway;
    }
}
