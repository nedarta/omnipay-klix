<?php

namespace Omnipay\Klix\Tests\Client\Contract;

use Omnipay\Klix\Client\KlixClientInterface;
use Omnipay\Klix\Exception\KlixApiException;
use Omnipay\Klix\Tests\TestCase;

/**
 * Behaviour every `KlixClientInterface` implementation must share.
 *
 * Concrete tests provide a client and a way to script the next HTTP exchange;
 * the assertions stay independent of the transport.
 */
abstract class KlixClientContractTestCase extends TestCase
{
    abstract protected function client(): KlixClientInterface;

    protected function queueJson(int $status, string $body): void
    {
        throw new \LogicException('queueJson() must be implemented');
    }

    protected function queueTransportFailure(): void
    {
        throw new \LogicException('queueTransportFailure() must be implemented');
    }

    public function testCreatePurchaseReturnsTheDecodedBody(): void
    {
        $this->queueJson(201, '{"id":"purchase-id","status":"created"}');

        $result = $this->client()->createPurchase(['brand_id' => 'brand-1']);

        self::assertSame('purchase-id', $result['id']);
        self::assertSame('created', $result['status']);
    }

    public function testLookupReturnsTheDecodedBody(): void
    {
        $this->queueJson(200, '{"id":"purchase-id","status":"paid"}');

        $result = $this->client()->getPurchase('purchase-id');

        self::assertSame('purchase-id', $result['id']);
        self::assertSame('paid', $result['status']);
    }

    public function testApiErrorsExposeStatusAndKlixCode(): void
    {
        $this->queueJson(
            400,
            '{"purchase":{"products":[{"message":"Ensure this field has at least 1 elements.","code":"min_length"}]}}'
        );

        try {
            $this->client()->createPurchase(['brand_id' => 'brand-1']);
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertSame('min_length', $exception->getKlixCode());
            self::assertSame(
                'Ensure this field has at least 1 elements.',
                $exception->getMessage()
            );
            self::assertArrayHasKey('purchase.products', $exception->getFieldErrors());
        }
    }

    public function testTransportFailuresExposeAConnectionError(): void
    {
        $this->queueTransportFailure();

        try {
            $this->client()->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(0, $exception->getStatusCode());
            self::assertSame('connection_error', $exception->getKlixCode());
            self::assertNotSame('', $exception->getMessage());
        }
    }

    public function testAnEmptyResponseBecomesAnEmptyArray(): void
    {
        $this->queueJson(200, '');

        self::assertSame([], $this->client()->getPurchase('purchase-id'));
    }

    public function testInvalidJsonIsAnInvalidResponseError(): void
    {
        $this->queueJson(200, '<html>gateway error</html>');

        try {
            $this->client()->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame('invalid_response', $exception->getKlixCode());
        }
    }

    public function testRefundPaymentVariantsAreReturnedUnchanged(): void
    {
        foreach (['success', 'succeeded', 'paid', 'pending', null] as $status) {
            $payload = [
                'id' => 'refund-id',
                'payment' => ['amount' => 100, 'currency' => 'EUR', 'payment_type' => 'refund'],
            ];

            if ($status !== null) {
                $payload['status'] = $status;
            }

            $this->queueJson(200, (string) json_encode($payload));

            $result = $this->client()->refundPurchase('purchase-id', 100, 'Janis Kalnins');

            self::assertSame('refund-id', $result['id']);
            self::assertSame('refund', $result['payment']['payment_type']);

            if ($status === null) {
                self::assertArrayNotHasKey('status', $result);
            } else {
                self::assertSame($status, $result['status']);
            }
        }
    }

    public function testAPendingRefundPurchaseIsReturnedUnchanged(): void
    {
        $this->queueJson(200, '{"id":"purchase-id","status":"pending_refund"}');

        $result = $this->client()->refundPurchase('purchase-id');

        self::assertSame('purchase-id', $result['id']);
        self::assertSame('pending_refund', $result['status']);
    }
}
