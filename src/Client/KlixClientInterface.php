<?php

namespace Omnipay\Klix\Client;

use Omnipay\Klix\Exception\KlixApiException;

/**
 * The only HTTP surface the gateway uses.
 *
 * Implementations take and return plain arrays (the decoded Klix JSON) so the
 * Omnipay layer never depends on the SDK's models, which are a lossy subset of
 * the API (see docs/klix-notes.md).
 *
 * All methods throw {@see KlixApiException} when Klix refuses the call or the
 * connection fails.
 */
interface KlixClientInterface
{
    /**
     * One host for test and live; the credentials decide which.
     */
    public const DEFAULT_BASE = 'https://portal.klix.app/api/v1/';

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createPurchase(array $payload): array;

    /**
     * @return array<string, mixed>
     */
    public function getPurchase(string $purchaseId): array;

    /**
     * @return array<string, mixed> A Payment object, or a Purchase in status pending_refund.
     */
    public function refundPurchase(string $purchaseId, ?int $amount = null, ?string $clientName = null): array;

    /**
     * @return array<string, mixed>
     */
    public function capturePurchase(string $purchaseId, ?int $amount = null): array;

    /**
     * @return array<string, mixed>
     */
    public function releasePurchase(string $purchaseId): array;

    /**
     * @return array<string, mixed>
     */
    public function cancelPurchase(string $purchaseId): array;
}
