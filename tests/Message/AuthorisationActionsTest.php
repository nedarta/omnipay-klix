<?php

namespace Omnipay\Klix\Tests\Message;

use Omnipay\Klix\Gateway;
use Omnipay\Klix\Message\CaptureResponse;
use Omnipay\Klix\Message\ReleaseResponse;
use Omnipay\Klix\Message\VoidResponse;
use Omnipay\Klix\Tests\Mock\MockKlixClient;
use Omnipay\Klix\Tests\TestCase;

final class AuthorisationActionsTest extends TestCase
{
    public function testCaptureSendsTheOptionalAmount(): void
    {
        $client = new MockKlixClient();
        $client->captureResponse = ['id' => 'purchase-id', 'status' => 'paid'];

        $response = $this->gateway($client)->capture([
            'transactionReference' => 'purchase-id',
            'amount' => '5.00',
        ])->send();

        self::assertInstanceOf(CaptureResponse::class, $response);
        self::assertTrue($response->isSuccessful());
        self::assertSame([[
            'method' => 'capturePurchase',
            'arguments' => ['purchase-id', 500],
        ]], $client->calls);
    }

    public function testCaptureWithoutAmountCapturesEverything(): void
    {
        $client = new MockKlixClient();
        $client->captureResponse = ['id' => 'purchase-id', 'status' => 'paid'];

        $this->gateway($client)->capture(['transactionReference' => 'purchase-id'])->send();

        self::assertSame([[
            'method' => 'capturePurchase',
            'arguments' => ['purchase-id', null],
        ]], $client->calls);
    }

    public function testAPendingCaptureIsNotSuccessfulYet(): void
    {
        $client = new MockKlixClient();
        $client->captureResponse = ['id' => 'purchase-id', 'status' => 'pending_capture'];

        $response = $this->gateway($client)->capture(['transactionReference' => 'purchase-id'])->send();

        self::assertFalse($response->isSuccessful());
        self::assertTrue($response->isPending());
    }

    public function testVoidCancelsThePurchase(): void
    {
        $client = new MockKlixClient();
        $client->cancelResponse = ['id' => 'purchase-id', 'status' => 'cancelled'];

        $response = $this->gateway($client)->void(['transactionReference' => 'purchase-id'])->send();

        self::assertInstanceOf(VoidResponse::class, $response);
        self::assertTrue($response->isSuccessful());
        self::assertSame([[
            'method' => 'cancelPurchase',
            'arguments' => ['purchase-id'],
        ]], $client->calls);
    }

    public function testReleaseFreesTheHold(): void
    {
        $client = new MockKlixClient();
        $client->releaseResponse = ['id' => 'purchase-id', 'status' => 'released'];

        $response = $this->gateway($client)->release(['transactionReference' => 'purchase-id'])->send();

        self::assertInstanceOf(ReleaseResponse::class, $response);
        self::assertTrue($response->isSuccessful());
        self::assertSame([[
            'method' => 'releasePurchase',
            'arguments' => ['purchase-id'],
        ]], $client->calls);
    }

    public function testAPendingReleaseIsNotSuccessfulYet(): void
    {
        $client = new MockKlixClient();
        $client->releaseResponse = ['id' => 'purchase-id', 'status' => 'pending_release'];

        $response = $this->gateway($client)->release(['transactionReference' => 'purchase-id'])->send();

        self::assertFalse($response->isSuccessful());
        self::assertTrue($response->isPending());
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
