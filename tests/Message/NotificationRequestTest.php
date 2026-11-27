<?php

namespace Omnipay\Klix\Tests\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Exception\InvalidResponseException;
use Omnipay\Common\Message\NotificationInterface;
use Omnipay\Klix\Gateway;
use Omnipay\Klix\Message\NotificationResponse;
use Omnipay\Klix\Tests\TestCase;
use Symfony\Component\HttpFoundation\Request as HttpRequest;

final class NotificationRequestTest extends TestCase
{
    public function testItVerifiesTheSignedExampleFromTheSdk(): void
    {
        $notification = $this->gateway($this->signedExample())->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_PENDING, $notification->getTransactionStatus());
        self::assertSame('purchase.created', $notification->getEventType());
        self::assertFalse($notification->isSuccessful());
    }

    public function testAPublicKeyWithLiteralBackslashNIsAccepted(): void
    {
        $key = str_replace("\n", '\\n', $this->fixtureRaw('callback-public-key.pem'));

        $notification = $this->gateway($this->signedExample(), $key)->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_PENDING, $notification->getTransactionStatus());
    }

    public function testSendReturnsTheNotification(): void
    {
        $notification = $this->gateway($this->signedExample())->acceptNotification()->send();

        self::assertInstanceOf(NotificationResponse::class, $notification);
        self::assertSame(NotificationInterface::STATUS_PENDING, $notification->getTransactionStatus());
    }

    public function testATamperedBodyIsRejected(): void
    {
        $request = $this->signedExample($this->fixtureRaw('callback-purchase-created.json') . ' ');

        $this->expectException(InvalidResponseException::class);

        $this->gateway($request)->acceptNotification()->getTransactionStatus();
    }

    public function testAMissingSignatureIsRejected(): void
    {
        $request = new HttpRequest(
            [],
            [],
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $this->fixtureRaw('callback-purchase-created.json')
        );

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('X-Signature');

        $this->gateway($request)->acceptNotification()->getTransactionStatus();
    }

    public function testAMissingPublicKeyIsRejected(): void
    {
        $gateway = $this->gateway($this->signedExample(), '');

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('publicKey');

        $gateway->acceptNotification()->getTransactionStatus();
    }

    public function testAnEmptyBodyIsRejected(): void
    {
        $request = new HttpRequest([], [], [], [], [], ['CONTENT_TYPE' => 'application/json'], '');

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('body');

        $this->gateway($request)->acceptNotification()->getTransactionStatus();
    }

    public function testAPaidPayloadIsCompleted(): void
    {
        $response = $this->response($this->fixture('purchase-paid.json'));

        self::assertSame(NotificationInterface::STATUS_COMPLETED, $response->getTransactionStatus());
        self::assertTrue($response->isSuccessful());
        self::assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $response->getTransactionReference());
    }

    public function testAPaymentFailureIsFailed(): void
    {
        $payload = $this->fixture('purchase-created.json');
        $payload['status'] = 'error';
        $payload['event_type'] = 'purchase.payment_failure';

        self::assertSame(
            NotificationInterface::STATUS_FAILED,
            $this->response($payload)->getTransactionStatus()
        );
    }

    public function testAHeldPurchaseIsPending(): void
    {
        $payload = $this->fixture('purchase-created.json');
        $payload['status'] = 'hold';
        $payload['event_type'] = 'purchase.hold';

        self::assertSame(
            NotificationInterface::STATUS_PENDING,
            $this->response($payload)->getTransactionStatus()
        );
    }

    public function testARefundPaymentUsesThePurchaseReference(): void
    {
        $response = $this->response([
            'id' => 'refund-payment-id',
            'event_type' => 'payment.refunded',
            'related_to' => ['type' => 'purchase', 'id' => 'purchase-id'],
            'payment' => ['amount' => 100, 'currency' => 'EUR', 'payment_type' => 'refund'],
        ]);

        self::assertSame('purchase-id', $response->getTransactionReference());
        self::assertSame(NotificationInterface::STATUS_COMPLETED, $response->getTransactionStatus());
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(array $payload): NotificationResponse
    {
        return new NotificationResponse($this->gateway($this->signedExample())->acceptNotification(), $payload);
    }

    private function signedExample(string $body = ''): HttpRequest
    {
        $request = new HttpRequest(
            [],
            [],
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $body !== '' ? $body : $this->fixtureRaw('callback-purchase-created.json')
        );
        $request->headers->set('X-Signature', $this->fixtureRaw('callback-purchase-created.sig'));

        return $request;
    }

    private function gateway(HttpRequest $httpRequest, ?string $publicKey = null): Gateway
    {
        $gateway = new Gateway(null, $httpRequest);
        $gateway->initialize([
            'brandId' => 'brand-1',
            'apiKey' => 'secret',
            'publicKey' => $publicKey ?? $this->fixtureRaw('callback-public-key.pem'),
        ]);

        return $gateway;
    }
}
