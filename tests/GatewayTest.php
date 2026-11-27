<?php

namespace Omnipay\Klix\Tests;

use Omnipay\Klix\Gateway;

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
}
