<?php

namespace Omnipay\Klix\Tests\Message;

use Omnipay\Klix\Exception\KlixApiException;
use Omnipay\Klix\Gateway;
use Omnipay\Klix\Message\CompletePurchaseResponse;
use Omnipay\Klix\Message\ErrorResponse;
use Omnipay\Klix\Message\FetchTransactionResponse;
use Omnipay\Klix\Tests\Mock\MockKlixClient;
use Omnipay\Klix\Tests\TestCase;

final class FetchTransactionRequestTest extends TestCase
{
    public function testAPaidPurchaseIsSuccessful(): void
    {
        $client = new MockKlixClient();
        $client->getPurchaseResponse = $this->fixture('purchase-paid.json');

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertInstanceOf(FetchTransactionResponse::class, $response);
        self::assertTrue($response->isSuccessful());
        self::assertFalse($response->isPending());
        self::assertFalse($response->isCancelled());
        self::assertSame('paid', $response->getStatus());
        self::assertSame(100, $response->getAmountInteger());
        self::assertSame('EUR', $response->getCurrency());
        self::assertFalse($response->isAuthorized());
        self::assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $response->getTransactionReference());
        self::assertSame('ORDER-1001', $response->getTransactionId());
        self::assertSame([['getPurchase', ['0f8fad5b-d9cb-469f-a165-70867728950e']]], $this->calls($client));
    }

    public function testACreatedPurchaseIsPending(): void
    {
        $client = new MockKlixClient();
        $client->getPurchaseResponse = $this->fixture('purchase-created.json');

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertInstanceOf(FetchTransactionResponse::class, $response);
        self::assertFalse($response->isSuccessful());
        self::assertTrue($response->isPending());
        self::assertFalse($response->isCancelled());
        self::assertSame('created', $response->getStatus());
    }

    public function testAFailedPurchaseIsFailedNotCancelled(): void
    {
        $purchase = $this->fixture('purchase-created.json');
        $purchase['status'] = 'error';
        $purchase['transaction_data']['attempts'] = [[
            'type' => 'execute',
            'successful' => false,
            'error' => ['code' => 'insufficient_funds', 'message' => 'Insufficient funds'],
        ]];

        $client = new MockKlixClient();
        $client->getPurchaseResponse = $purchase;

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertFalse($response->isSuccessful());
        self::assertTrue($response->isFailed());
        self::assertFalse($response->isCancelled());
        self::assertSame('Insufficient funds', $response->getMessage());
        self::assertInstanceOf(FetchTransactionResponse::class, $response);
        self::assertSame('insufficient_funds', $response->getPaymentErrorCode());
    }

    public function testACancelledPurchaseIsCancelled(): void
    {
        $purchase = $this->fixture('purchase-created.json');
        $purchase['status'] = 'cancelled';

        $client = new MockKlixClient();
        $client->getPurchaseResponse = $purchase;

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertTrue($response->isCancelled());
        self::assertFalse($response->isFailed());
    }

    public function testCompletePurchaseUsesTheSameLookupWithItsOwnResponse(): void
    {
        $client = new MockKlixClient();
        $client->getPurchaseResponse = $this->fixture('purchase-paid.json');

        $response = $this->gateway($client)->completePurchase([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertInstanceOf(CompletePurchaseResponse::class, $response);
        self::assertTrue($response->isSuccessful());
        self::assertSame(100, $response->getAmountInteger());
    }

    public function testAReleasingHoldIsPending(): void
    {
        $client = new MockKlixClient();
        $client->getPurchaseResponse = $this->fixture('purchase-hold.json');

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '5a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d',
        ])->send();

        self::assertFalse($response->isSuccessful());
        self::assertTrue($response->isPending());
        self::assertTrue($response->isAuthorized());
        self::assertFalse($response->isCancelled());
        self::assertSame('hold', $response->getStatus());
    }

    public function testAPreauthorizedPurchaseIsAuthorized(): void
    {
        $purchase = $this->fixture('purchase-created.json');
        $purchase['status'] = 'preauthorized';

        $client = new MockKlixClient();
        $client->getPurchaseResponse = $purchase;

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '0f8fad5b-d9cb-469f-a165-70867728950e',
        ])->send();

        self::assertTrue($response->isAuthorized());
        self::assertTrue($response->isPending());
        self::assertFalse($response->isSuccessful());
    }

    public function testAPartiallyCapturedPurchaseReportsTheCapturedTotal(): void
    {
        $client = new MockKlixClient();
        $client->getPurchaseResponse = $this->fixture('purchase-captured.json');

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '6b2c3d4e-5f6a-4b7c-8d9e-0f1a2b3c4d5e',
        ])->send();

        self::assertTrue($response->isSuccessful());
        self::assertSame('paid', $response->getStatus());
        self::assertSame(150, $response->getAmountInteger());
    }

    public function testAReleasedPurchaseIsNeitherSuccessfulNorCancelled(): void
    {
        $client = new MockKlixClient();
        $client->getPurchaseResponse = $this->fixture('purchase-released.json');

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '7c3d4e5f-6a7b-4c8d-9e0f-1a2b3c4d5e6f',
        ])->send();

        self::assertFalse($response->isSuccessful());
        self::assertFalse($response->isPending());
        self::assertFalse($response->isCancelled());
        self::assertSame('released', $response->getStatus());
        self::assertSame(200, $response->getAmountInteger());
    }

    public function testAPartiallyRefundedPurchaseIsNoLongerSuccessful(): void
    {
        $client = new MockKlixClient();
        $client->getPurchaseResponse = $this->fixture('purchase-refunded.json');

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '8d4e5f6a-7b8c-4d9e-8f0a-1b2c3d4e5f60',
        ])->send();

        self::assertFalse($response->isSuccessful());
        self::assertFalse($response->isPending());
        self::assertFalse($response->isCancelled());
        self::assertSame('refunded', $response->getStatus());
    }

    public function testAnUnknownPurchaseBecomesAnErrorResponse(): void
    {
        $client = new MockKlixClient();
        $client->exception = new KlixApiException('Not found.', 404, 'http_error');

        $response = $this->gateway($client)->fetchTransaction([
            'transactionReference' => '00000000-0000-0000-0000-000000000000',
        ])->send();

        self::assertInstanceOf(ErrorResponse::class, $response);
        self::assertFalse($response->isSuccessful());
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('Not found.', $response->getMessage());
    }

    public function testItRequiresATransactionReference(): void
    {
        $this->expectException(\Omnipay\Common\Exception\InvalidRequestException::class);

        $this->gateway(new MockKlixClient())->fetchTransaction([])->send();
    }

    /**
     * @return list<array{string, list<mixed>}>
     */
    private function calls(MockKlixClient $client): array
    {
        return array_map(
            static fn (array $call): array => [$call['method'], $call['arguments']],
            $client->calls
        );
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
