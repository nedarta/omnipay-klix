<?php

namespace Omnipay\Klix\Tests\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\ItemBag;
use Omnipay\Klix\Exception\KlixApiException;
use Omnipay\Klix\Gateway;
use Omnipay\Klix\Message\ErrorResponse;
use Omnipay\Klix\Message\PurchaseResponse;
use Omnipay\Klix\Tests\Mock\MockKlixClient;
use Omnipay\Klix\Tests\TestCase;

final class PurchaseRequestTest extends TestCase
{
    public function testItBuildsTheKlixPurchasePayload(): void
    {
        $request = $this->gateway()->purchase([
            'amount' => '12.34',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'cancelUrl' => 'https://shop.test/cancel',
            'notifyUrl' => 'https://shop.test/notify',
            'transactionId' => 'ORDER-7',
            'description' => 'Order 7',
            'clientEmail' => 'buyer@example.com',
            'paymentMethod' => 'klix',
            'language' => 'lv',
        ]);

        $data = $request->getData();

        self::assertSame('brand-1', $data['brand_id']);
        self::assertSame(['email' => 'buyer@example.com'], $data['client']);
        self::assertSame('EUR', $data['purchase']['currency']);
        self::assertSame('lv', $data['purchase']['language']);
        self::assertSame([[
            'name' => 'Order 7',
            'quantity' => 1,
            'price' => 1234,
        ]], $data['purchase']['products']);
        self::assertSame('ORDER-7', $data['reference']);
        self::assertSame('https://shop.test/ok', $data['success_redirect']);
        self::assertSame('https://shop.test/cancel', $data['failure_redirect']);
        self::assertSame('https://shop.test/ok', $data['pending_redirect']);
        self::assertSame('https://shop.test/cancel', $data['cancel_redirect']);
        self::assertSame('https://shop.test/notify', $data['success_callback']);
        self::assertSame(['klix'], $data['payment_method_whitelist']);
        self::assertArrayNotHasKey('skip_capture', $data);
    }

    public function testFailureUrlOverridesTheReturnUrl(): void
    {
        $data = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'failureUrl' => 'https://shop.test/fail',
            'description' => 'Order',
            'clientEmail' => 'buyer@example.com',
        ])->getData();

        self::assertSame('https://shop.test/fail', $data['failure_redirect']);
        self::assertSame('https://shop.test/ok', $data['pending_redirect']);
    }

    public function testPendingUrlAndDelayAreForwarded(): void
    {
        $data = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'pendingUrl' => 'https://shop.test/pending',
            'pendingRedirectDelay' => 5,
            'description' => 'Order',
            'clientEmail' => 'buyer@example.com',
        ])->getData();

        self::assertSame('https://shop.test/pending', $data['pending_redirect']);
        self::assertSame(5, $data['pending_redirect_delay']);
    }

    public function testAnOutOfRangePendingDelayIsRejected(): void
    {
        $request = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'pendingRedirectDelay' => 181,
            'description' => 'Order',
            'clientEmail' => 'buyer@example.com',
        ]);

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('pendingRedirectDelay');

        $request->getData();
    }

    public function testItemsAreConvertedToProductsInMinorUnits(): void
    {
        $items = new ItemBag([
            ['name' => 'Widget', 'quantity' => 2, 'price' => '5.00'],
            ['name' => 'Gadget', 'quantity' => 1, 'price' => '0.99'],
        ]);

        $data = $this->gateway()->purchase([
            'amount' => '10.99',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'clientEmail' => 'buyer@example.com',
            'items' => $items,
        ])->getData();

        self::assertSame([
            ['name' => 'Widget', 'quantity' => 2.0, 'price' => 500],
            ['name' => 'Gadget', 'quantity' => 1.0, 'price' => 99],
        ], $data['purchase']['products']);
    }

    public function testItRejectsItemsThatDoNotAddUpToTheAmount(): void
    {
        $items = new ItemBag([
            ['name' => 'Widget', 'quantity' => 2, 'price' => '5.00'],
        ]);

        $request = $this->gateway()->purchase([
            'amount' => '9.99',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'clientEmail' => 'buyer@example.com',
            'items' => $items,
        ]);

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('does not match the amount');

        $request->getData();
    }

    public function testItTakesTheEmailFromTheCard(): void
    {
        $request = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'description' => 'Order',
            'card' => ['email' => 'card@example.com'],
        ]);

        self::assertSame(['email' => 'card@example.com'], $request->getData()['client']);
    }

    public function testSkipCaptureIsOnlySentWhenEnabled(): void
    {
        $request = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'description' => 'Order',
            'clientEmail' => 'buyer@example.com',
            'skipCapture' => true,
        ]);

        self::assertTrue($request->getData()['skip_capture']);
    }

    public function testItRequiresAClientEmail(): void
    {
        $request = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'description' => 'Order',
        ]);

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('clientEmail');

        $request->getData();
    }

    public function testItRequiresAReturnUrl(): void
    {
        $request = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'clientEmail' => 'buyer@example.com',
            'description' => 'Order',
        ]);

        $this->expectException(InvalidRequestException::class);

        $request->getData();
    }

    public function testItRejectsAnOverlongReference(): void
    {
        $request = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'clientEmail' => 'buyer@example.com',
            'description' => 'Order',
            'transactionId' => str_repeat('x', 129),
        ]);

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('transactionId');

        $request->getData();
    }

    public function testTheKlixClientIsReusedWithinARequest(): void
    {
        $request = $this->gateway()->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'description' => 'Order',
            'clientEmail' => 'buyer@example.com',
        ]);

        self::assertSame($request->getKlixClient(), $request->getKlixClient());
    }

    public function testSendReturnsARedirectToTheCheckout(): void
    {
        $client = new MockKlixClient();
        $client->createPurchaseResponse = $this->fixture('purchase-created.json');

        $response = $this->gateway($client)->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'clientEmail' => 'buyer@example.com',
            'description' => 'Order',
        ])->send();

        self::assertInstanceOf(PurchaseResponse::class, $response);
        self::assertTrue($response->isRedirect());
        self::assertFalse($response->isSuccessful());
        self::assertSame(
            'https://portal.klix.app/p/0f8fad5b-d9cb-469f-a165-70867728950e/',
            $response->getRedirectUrl()
        );
        self::assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $response->getTransactionReference());
        self::assertSame('GET', $response->getRedirectMethod());
    }

    public function testApiErrorsBecomeAnErrorResponse(): void
    {
        $client = new MockKlixClient();
        $client->exception = new KlixApiException(
            'Ensure this field has at least 1 elements.',
            400,
            'min_length',
            ['purchase.products' => [['message' => 'Ensure this field has at least 1 elements.', 'code' => 'min_length']]]
        );

        $response = $this->gateway($client)->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'returnUrl' => 'https://shop.test/ok',
            'clientEmail' => 'buyer@example.com',
            'description' => 'Order',
        ])->send();

        self::assertInstanceOf(ErrorResponse::class, $response);
        self::assertFalse($response->isSuccessful());
        self::assertFalse($response->isRedirect());
        self::assertSame('min_length', $response->getCode());
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('Ensure this field has at least 1 elements.', $response->getMessage());
        self::assertArrayHasKey('purchase.products', $response->getFieldErrors());
    }

    private function gateway(?MockKlixClient $client = null): Gateway
    {
        $gateway = new Gateway();
        $gateway->initialize([
            'brandId' => 'brand-1',
            'apiKey' => 'secret',
        ]);

        if ($client !== null) {
            $gateway->setParameter('klixClient', $client);
        }

        return $gateway;
    }
}
