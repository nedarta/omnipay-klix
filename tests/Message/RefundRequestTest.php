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
        self::assertFalse($response->isPending());
        self::assertFalse($response->isSettled(), 'A Payment without a status is accepted, not settled');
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

    public function testTheObservedRefundPaymentIsSuccessfulAndSettled(): void
    {
        $client = new MockKlixClient();
        $client->refundResponse = $this->fixture('refund-payment.json');

        $response = $this->gateway($client)->refund([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertInstanceOf(RefundResponse::class, $response);
        self::assertTrue($response->isSuccessful());
        self::assertFalse($response->isPending());
        self::assertTrue($response->isSettled());
        self::assertSame('success', $response->getStatus());
        self::assertSame('99999999-8888-7777-6666-555555555555', $response->getRefundId());
        self::assertSame(50, $response->getAmountInteger());
    }

    /**
     * Acceptance (`isSuccessful`) and settlement (`isSettled`) are deliberately
     * separate: `pending`/`pending_refund` are accepted but not finished.
     */
    public function testEveryRefundPaymentStatusShape(): void
    {
        $cases = [
            'success' => [true, false, true],
            'succeeded' => [true, false, true],
            'paid' => [true, false, true],
            'pending' => [true, true, false],
            'no status' => [true, false, false],
            'processing' => [false, false, false],
        ];

        foreach ($cases as $label => [$successful, $pending, $settled]) {
            $payload = [
                'id' => 'refund-id',
                'payment' => ['amount' => 100, 'currency' => 'EUR', 'payment_type' => 'refund'],
            ];

            if ($label !== 'no status') {
                $payload['status'] = $label;
            }

            $response = $this->refund($payload);

            self::assertSame($successful, $response->isSuccessful(), 'isSuccessful() for ' . $label);
            self::assertSame($pending, $response->isPending(), 'isPending() for ' . $label);
            self::assertSame($settled, $response->isSettled(), 'isSettled() for ' . $label);
        }
    }

    public function testEveryRefundPurchaseStatusShape(): void
    {
        $cases = [
            'pending_refund' => [true, true, false],
            'refunded' => [true, false, true],
            'error' => [false, false, false],
        ];

        foreach ($cases as $label => [$successful, $pending, $settled]) {
            $response = $this->refund([
                'id' => 'purchase-id',
                'status' => $label,
            ]);

            self::assertSame($successful, $response->isSuccessful(), 'isSuccessful() for ' . $label);
            self::assertSame($pending, $response->isPending(), 'isPending() for ' . $label);
            self::assertSame($settled, $response->isSettled(), 'isSettled() for ' . $label);
        }
    }

    public function testAFailedRefundIsNotSuccessful(): void
    {
        $response = $this->refund(['id' => 'purchase-id', 'status' => 'error']);

        self::assertFalse($response->isSuccessful());
        self::assertTrue($response->isFailed());
        self::assertFalse($response->isSettled());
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

    /**
     * @param array<string, mixed> $payload
     */
    private function refund(array $payload): RefundResponse
    {
        $client = new MockKlixClient();
        $client->refundResponse = $payload;

        $response = $this->gateway($client)->refund([
            'transactionReference' => 'purchase-id',
        ])->send();

        self::assertInstanceOf(RefundResponse::class, $response);

        return $response;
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
