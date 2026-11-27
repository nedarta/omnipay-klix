<?php

namespace Omnipay\Klix\Tests\E2E;

use Omnipay\Klix\Gateway;
use Omnipay\Klix\Message\PurchaseResponse;
use Omnipay\Klix\Tests\TestCase;

/**
 * Talks to the real Klix sandbox. Skipped unless credentials are provided:
 *
 *   KLIX_BRAND_ID=... KLIX_API_KEY=... vendor/bin/phpunit --testsuite e2e
 */
final class SandboxTest extends TestCase
{
    public function testACreatedPurchaseCanBeFetchedBack(): void
    {
        $brandId = getenv('KLIX_BRAND_ID');
        $apiKey = getenv('KLIX_API_KEY');

        if (!is_string($brandId) || $brandId === '' || !is_string($apiKey) || $apiKey === '') {
            self::markTestSkipped('Set KLIX_BRAND_ID and KLIX_API_KEY to run the sandbox test.');
        }

        $gateway = new Gateway();
        $gateway->initialize([
            'brandId' => $brandId,
            'apiKey' => $apiKey,
        ]);

        $reference = 'OMNIPAY-E2E-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));

        $response = $gateway->purchase([
            'amount' => '1.00',
            'currency' => 'EUR',
            'description' => 'Omnipay sandbox test',
            'transactionId' => $reference,
            'clientEmail' => 'sandbox@example.com',
            'returnUrl' => 'https://example.com/klix/ok',
            'failureUrl' => 'https://example.com/klix/fail',
        ])->send();

        self::assertInstanceOf(PurchaseResponse::class, $response);
        self::assertTrue($response->isRedirect());
        self::assertNotEmpty($response->getRedirectUrl());
        self::assertStringStartsWith('https://', (string) $response->getRedirectUrl());

        $purchaseId = $response->getTransactionReference();
        self::assertNotNull($purchaseId);

        $fetched = $gateway->fetchTransaction([
            'transactionReference' => $purchaseId,
        ])->send();

        self::assertTrue($fetched->isSuccessful() || $fetched->isPending(), 'Unexpected status: ' . (string) $fetched->getStatus());
        self::assertSame($purchaseId, $fetched->getTransactionReference());
        self::assertSame(100, $fetched->getAmountInteger());
        self::assertSame('EUR', $fetched->getCurrency());
    }
}
