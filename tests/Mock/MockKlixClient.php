<?php

namespace Omnipay\Klix\Tests\Mock;

use Omnipay\Klix\Client\KlixClientInterface;
use Omnipay\Klix\Exception\KlixApiException;

/**
 * In-memory `KlixClientInterface` for unit tests: records calls, returns canned
 * payloads and can simulate an API failure.
 */
final class MockKlixClient implements KlixClientInterface
{
    /**
     * @var list<array{method: string, arguments: list<mixed>}>
     */
    public array $calls = [];

    /**
     * @var array<string, mixed>
     */
    public array $createPurchaseResponse = [];

    /**
     * @var array<string, mixed>
     */
    public array $getPurchaseResponse = [];

    /**
     * @var array<string, mixed>
     */
    public array $refundResponse = [];

    /**
     * @var array<string, mixed>
     */
    public array $captureResponse = [];

    /**
     * @var array<string, mixed>
     */
    public array $releaseResponse = [];

    /**
     * @var array<string, mixed>
     */
    public array $cancelResponse = [];

    public ?KlixApiException $exception = null;

    public function createPurchase(array $payload): array
    {
        return $this->record('createPurchase', [$payload], $this->createPurchaseResponse);
    }

    public function getPurchase(string $purchaseId): array
    {
        return $this->record('getPurchase', [$purchaseId], $this->getPurchaseResponse);
    }

    public function refundPurchase(string $purchaseId, ?int $amount = null, ?string $clientName = null): array
    {
        return $this->record('refundPurchase', [$purchaseId, $amount, $clientName], $this->refundResponse);
    }

    public function capturePurchase(string $purchaseId, ?int $amount = null): array
    {
        return $this->record('capturePurchase', [$purchaseId, $amount], $this->captureResponse);
    }

    public function releasePurchase(string $purchaseId): array
    {
        return $this->record('releasePurchase', [$purchaseId], $this->releaseResponse);
    }

    public function cancelPurchase(string $purchaseId): array
    {
        return $this->record('cancelPurchase', [$purchaseId], $this->cancelResponse);
    }

    /**
     * @param list<mixed> $arguments
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    private function record(string $method, array $arguments, array $response): array
    {
        $this->calls[] = ['method' => $method, 'arguments' => $arguments];

        if ($this->exception !== null) {
            throw $this->exception;
        }

        return $response;
    }
}
