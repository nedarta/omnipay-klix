<?php

namespace Omnipay\Klix\Tests;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Omnipay\Klix\Gateway;
use Omnipay\Klix\Tests\Mock\RecordingHttpClient;

final class GatewayTest extends TestCase
{
    public function testItIsNamedKlix(): void
    {
        self::assertSame('Klix', (new Gateway())->getName());
    }

    public function testDefaultParameters(): void
    {
        $parameters = (new Gateway())->getDefaultParameters();

        self::assertSame('', $parameters['brandId']);
        self::assertSame('', $parameters['apiKey']);
        self::assertSame('', $parameters['publicKey']);
        self::assertSame('', $parameters['webhookPublicKey']);
        self::assertFalse($parameters['testMode']);
        self::assertSame('https://portal.klix.app/api/v1/', $parameters['endpoint']);
    }

    public function testTestModeRoundTripsButDoesNotChangeTheEndpoint(): void
    {
        $gateway = new Gateway();
        $gateway->setBrandId('brand-1');
        $gateway->setApiKey('secret');
        $gateway->setTestMode(true);

        self::assertTrue($gateway->getTestMode());
        self::assertSame('https://portal.klix.app/api/v1/', $gateway->getEndpoint());
    }

    public function testSupportedOperations(): void
    {
        $gateway = new Gateway();

        self::assertTrue($gateway->supportsPurchase());
        self::assertTrue($gateway->supportsCompletePurchase());
        self::assertTrue($gateway->supportsFetchTransaction());
        self::assertTrue($gateway->supportsRefund());
        self::assertTrue($gateway->supportsCapture());
        self::assertTrue($gateway->supportsVoid());
        self::assertTrue($gateway->supportsAcceptNotification());
        self::assertFalse($gateway->supportsAuthorize());
        self::assertFalse($gateway->supportsCompleteAuthorize());
        self::assertFalse($gateway->supportsCreateCard());
        self::assertFalse($gateway->supportsDeleteCard());
        self::assertFalse($gateway->supportsUpdateCard());
    }

    public function testReleaseIsNotAdvertisedThroughASupportsMethod(): void
    {
        $gateway = new Gateway();

        // Omnipay v3 has no supportsRelease() convention. Adding one would be a
        // new method rather than an interface implementation.
        self::assertFalse(method_exists($gateway, 'supportsRelease'));
        self::assertTrue(method_exists($gateway, 'release'));
    }

    public function testItCreatesTheExpectedRequestClasses(): void
    {
        $gateway = new Gateway();

        self::assertInstanceOf(\Omnipay\Klix\Message\PurchaseRequest::class, $gateway->purchase());
        self::assertInstanceOf(\Omnipay\Klix\Message\CompletePurchaseRequest::class, $gateway->completePurchase());
        self::assertInstanceOf(\Omnipay\Klix\Message\FetchTransactionRequest::class, $gateway->fetchTransaction());
        self::assertInstanceOf(\Omnipay\Klix\Message\RefundRequest::class, $gateway->refund());
        self::assertInstanceOf(\Omnipay\Klix\Message\CaptureRequest::class, $gateway->capture());
        self::assertInstanceOf(\Omnipay\Klix\Message\VoidRequest::class, $gateway->void());
        self::assertInstanceOf(\Omnipay\Klix\Message\ReleaseRequest::class, $gateway->release());
        self::assertInstanceOf(\Omnipay\Klix\Message\NotificationRequest::class, $gateway->acceptNotification());
    }

    public function testGatewayParametersArePassedToRequests(): void
    {
        $gateway = new Gateway();
        $gateway->initialize([
            'brandId' => 'brand-1',
            'apiKey' => 'secret',
            'publicKey' => 'pem',
        ]);

        $request = $gateway->purchase();

        self::assertSame('brand-1', $request->getBrandId());
        self::assertSame('secret', $request->getApiKey());
    }

    public function testTheHttpClientPassedToOmnipayIsUsedByDefault(): void
    {
        $http = (new RecordingHttpClient())
            ->queue(new GuzzleResponse(201, [], $this->fixtureRaw('purchase-created.json')));

        $gateway = new Gateway($http);
        $gateway->initialize(['brandId' => 'brand-1', 'apiKey' => 'secret-key']);

        $response = $gateway->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'clientEmail' => 'buyer@example.com',
            'description' => 'Order',
        ])->send();

        self::assertTrue($response->isRedirect());
        self::assertSame('https://portal.klix.app/p/0f8fad5b-d9cb-469f-a165-70867728950e/', $response->getRedirectUrl());

        self::assertCount(1, $http->requests);
        self::assertSame('https://portal.klix.app/api/v1/purchases/', $http->requests[0]['uri']);
        self::assertSame('Bearer secret-key', $http->requests[0]['headers']['Authorization']);
    }
}
