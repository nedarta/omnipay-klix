<?php

namespace Omnipay\Klix\Tests\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Exception\InvalidResponseException;
use Omnipay\Common\Message\NotificationInterface;
use Omnipay\Klix\Gateway;
use Omnipay\Klix\Message\NotificationResponse;
use Omnipay\Klix\Tests\SignatureFactory;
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
        $request = $this->request($this->fixtureRaw('callback-purchase-created.json'));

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
        $request = $this->request('');

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('body');

        $this->gateway($request)->acceptNotification()->getTransactionStatus();
    }

    public function testAPublicKeyWithLiteralBackslashNIsAccepted(): void
    {
        $key = str_replace("\n", '\\n', $this->fixtureRaw('callback-public-key.pem'));

        $notification = $this->gateway($this->signedExample(), $key)->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_PENDING, $notification->getTransactionStatus());
    }

    public function testASignedPaidWebhookIsCompleted(): void
    {
        $payload = $this->fixture('purchase-paid.json');
        $payload['event_type'] = 'purchase.paid';

        $notification = $this->signedGateway($payload)->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_COMPLETED, $notification->getTransactionStatus());
        self::assertTrue($notification->isSuccessful());
        self::assertSame('purchase.paid', $notification->getEventType());
        self::assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $notification->getTransactionReference());
    }

    public function testASignedRefundWebhookUsesThePurchaseReference(): void
    {
        $payload = $this->fixture('refund-payment.json');
        $payload['event_type'] = 'payment.refunded';

        $notification = $this->signedGateway($payload)->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_PENDING, $notification->getTransactionStatus());
        self::assertFalse($notification->isSuccessful(), 'A refund must never report as paid');
        self::assertSame('payment.refunded', $notification->getEventType());
        self::assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $notification->getTransactionReference());
    }

    public function testRefundAndChargebackEventsAreNotReportedAsPaid(): void
    {
        foreach (['payment.refunded', 'payment.charged_back', 'payment.chargeback_reversed'] as $event) {
            $payload = $this->fixture('refund-payment.json');
            $payload['event_type'] = $event;

            $notification = $this->signedGateway($payload)->acceptNotification();

            self::assertSame(NotificationInterface::STATUS_PENDING, $notification->getTransactionStatus(), $event);
            self::assertFalse($notification->isSuccessful(), $event);
            self::assertSame($event, $notification->getEventType());
            self::assertSame($event === 'payment.refunded', $notification->isRefund(), $event);
            self::assertSame($event === 'payment.charged_back', $notification->isChargeback(), $event);
            self::assertSame(
                $event === 'payment.chargeback_reversed',
                $notification->isChargebackReversed(),
                $event
            );
        }
    }

    public function testAPaidNotificationIsNotAReversal(): void
    {
        $payload = $this->fixture('purchase-paid.json');
        $payload['event_type'] = 'purchase.paid';

        $notification = $this->signedGateway($payload)->acceptNotification();

        self::assertFalse($notification->isRefund());
        self::assertFalse($notification->isChargeback());
        self::assertFalse($notification->isChargebackReversed());
    }

    public function testACapturedEventIsCompleted(): void
    {
        $payload = $this->fixture('purchase-captured.json');
        $payload['event_type'] = 'purchase.captured';

        $notification = $this->signedGateway($payload)->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_COMPLETED, $notification->getTransactionStatus());
        self::assertTrue($notification->isSuccessful());
        self::assertSame('purchase.captured', $notification->getEventType());
    }

    public function testARefundWebhookWithoutRelatedToFallsBackToThePaymentId(): void
    {
        $payload = $this->fixture('refund-payment.json');
        $payload['event_type'] = 'payment.refunded';
        unset($payload['related_to']);

        $notification = $this->signedGateway($payload)->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_PENDING, $notification->getTransactionStatus());
        self::assertSame('99999999-8888-7777-6666-555555555555', $notification->getTransactionReference());
    }

    public function testDuplicateDeliveriesAreHandledIdentically(): void
    {
        $payload = $this->fixture('purchase-paid.json');
        $payload['event_type'] = 'purchase.paid';
        $signed = SignatureFactory::sign($payload);

        $statuses = [];

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $notification = $this->gateway(
                $this->request($signed['body'], $signed['signature']),
                $signed['publicKey']
            )->acceptNotification();

            $statuses[] = $notification->getTransactionStatus();
        }

        // Notifications are stateless: a retry is verified and mapped again.
        self::assertSame([NotificationInterface::STATUS_COMPLETED, NotificationInterface::STATUS_COMPLETED], $statuses);
    }

    public function testAnUnknownEventTypeFallsBackToThePurchaseStatus(): void
    {
        $payload = $this->fixture('purchase-created.json');
        $payload['event_type'] = 'payout.created';

        $notification = $this->signedGateway($payload)->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_PENDING, $notification->getTransactionStatus());
        self::assertSame('payout.created', $notification->getEventType());
    }

    public function testAPaidCallbackDoesNotDependOnTheCustomerReturning(): void
    {
        // Klix may deliver the callback while the customer is still on the
        // checkout page; the handler only needs the body and the key.
        $payload = $this->fixture('purchase-paid.json');
        $payload['event_type'] = 'purchase.paid';

        $notification = $this->signedGateway($payload)->acceptNotification();

        self::assertSame(NotificationInterface::STATUS_COMPLETED, $notification->getTransactionStatus());
        self::assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $notification->getTransactionReference());
    }

    public function testAValidlySignedNonJsonBodyIsRejected(): void
    {
        $signed = SignatureFactory::signRaw('{not json');

        $this->expectException(InvalidResponseException::class);
        $this->expectExceptionMessage('not valid JSON');

        $this->gateway(
            $this->request($signed['body'], $signed['signature']),
            $signed['publicKey']
        )->acceptNotification()->getTransactionStatus();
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

    public function testAWebhookSignedWithItsOwnKeyIsAcceptedNextToTheCompanyKey(): void
    {
        $signed = SignatureFactory::sign(['event_type' => 'purchase.paid', 'status' => 'paid']);

        $gateway = $this->gateway($this->request($signed['body'], $signed['signature']));
        $gateway->setWebhookPublicKey($signed['publicKey']);

        self::assertSame(
            NotificationInterface::STATUS_COMPLETED,
            $gateway->acceptNotification()->getTransactionStatus()
        );
    }

    public function testACompanyKeyDeliveryIsStillAcceptedWhenAWebhookKeyIsSet(): void
    {
        $signed = SignatureFactory::sign(['event_type' => 'purchase.paid', 'status' => 'paid']);

        $gateway = $this->gateway($this->signedExample());
        $gateway->setWebhookPublicKey($signed['publicKey']);

        self::assertSame(
            NotificationInterface::STATUS_PENDING,
            $gateway->acceptNotification()->getTransactionStatus()
        );
    }

    public function testAWebhookKeyAloneIsEnough(): void
    {
        $signed = SignatureFactory::sign(['event_type' => 'purchase.paid', 'status' => 'paid']);

        $gateway = $this->gateway($this->request($signed['body'], $signed['signature']), '');
        $gateway->setWebhookPublicKey($signed['publicKey']);

        self::assertSame(
            NotificationInterface::STATUS_COMPLETED,
            $gateway->acceptNotification()->getTransactionStatus()
        );
    }

    public function testAWebhookKeyWithLiteralBackslashNIsAccepted(): void
    {
        $signed = SignatureFactory::sign(['event_type' => 'purchase.paid', 'status' => 'paid']);

        $gateway = $this->gateway($this->request($signed['body'], $signed['signature']), '');
        $gateway->setWebhookPublicKey(str_replace("\n", '\\n', $signed['publicKey']));

        self::assertSame(
            NotificationInterface::STATUS_COMPLETED,
            $gateway->acceptNotification()->getTransactionStatus()
        );
    }

    public function testADeliverySignedByNeitherKeyIsRejected(): void
    {
        $signed = SignatureFactory::sign(['event_type' => 'purchase.paid', 'status' => 'paid']);

        // Both configured keys are Klix's example key, but the body was signed
        // with the test key, so neither verifies.
        $gateway = $this->gateway($this->request($signed['body'], $signed['signature']));
        $gateway->setWebhookPublicKey($this->fixtureRaw('callback-public-key.pem'));

        $this->expectException(InvalidResponseException::class);

        $gateway->acceptNotification()->getTransactionStatus();
    }

    public function testTwoEmptyKeysAreStillRejected(): void
    {
        $gateway = $this->gateway($this->signedExample(), '');
        $gateway->setWebhookPublicKey('   ');

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('publicKey');

        $gateway->acceptNotification()->getTransactionStatus();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(array $payload): NotificationResponse
    {
        return new NotificationResponse($this->gateway($this->signedExample())->acceptNotification(), $payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function signedGateway(array $payload): Gateway
    {
        $signed = SignatureFactory::sign($payload);

        return $this->gateway(
            $this->request($signed['body'], $signed['signature']),
            $signed['publicKey']
        );
    }

    private function signedExample(string $body = ''): HttpRequest
    {
        return $this->request(
            $body !== '' ? $body : $this->fixtureRaw('callback-purchase-created.json'),
            $this->fixtureRaw('callback-purchase-created.sig')
        );
    }

    private function request(string $body, ?string $signature = null): HttpRequest
    {
        $request = new HttpRequest([], [], [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);

        if ($signature !== null) {
            $request->headers->set('X-Signature', $signature);
        }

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
