<?php

namespace Omnipay\Klix\Tests\Client;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Omnipay\Klix\Client\KlixSdkClient;
use Omnipay\Klix\Exception\KlixApiException;
use Omnipay\Klix\Tests\TestCase;

final class KlixSdkClientTest extends TestCase
{
    public function testItSendsAnAuthenticatedJsonRequestAndReturnsTheDecodedBody(): void
    {
        $history = [];
        $client = $this->client([
            new Response(201, ['Content-Type' => 'application/json'], $this->fixtureRaw('purchase-created.json')),
        ], $history);

        $result = $client->createPurchase(['brand_id' => 'brand-1', 'purchase' => ['products' => []]]);

        self::assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $result['id']);

        self::assertCount(1, $history);
        $request = $history[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.test/api/v1/purchases/', (string) $request->getUri());
        self::assertSame('Bearer secret-key', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertStringContainsString('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(
            ['brand_id' => 'brand-1', 'purchase' => ['products' => []]],
            json_decode((string) $request->getBody(), true)
        );
    }

    public function testItBuildsTheDocumentedEndpointPaths(): void
    {
        $history = [];
        $client = $this->client([
            new Response(200, [], '{"id":"purchase-id","status":"paid"}'),
            new Response(200, [], '{"id":"purchase-id","status":"paid"}'),
            new Response(200, [], '{"id":"purchase-id","status":"cancelled"}'),
            new Response(200, [], '{"id":"purchase-id","status":"released"}'),
            new Response(200, [], '{"id":"refund-id"}'),
        ], $history);

        $client->getPurchase('purchase-id');
        $client->capturePurchase('purchase-id', 250);
        $client->cancelPurchase('purchase-id');
        $client->releasePurchase('purchase-id');
        $client->refundPurchase('purchase-id', 100, 'Janis Kalnins');

        $requests = array_map(static fn (array $entry): Request => $entry['request'], $history);

        self::assertSame([
            'https://api.test/api/v1/purchases/purchase-id/',
            'https://api.test/api/v1/purchases/purchase-id/capture/',
            'https://api.test/api/v1/purchases/purchase-id/cancel/',
            'https://api.test/api/v1/purchases/purchase-id/release/',
            'https://api.test/api/v1/purchases/purchase-id/refund/',
        ], array_map(static fn (Request $request): string => (string) $request->getUri(), $requests));

        self::assertSame(['amount' => 250], json_decode((string) $requests[1]->getBody(), true));
        self::assertSame(
            ['amount' => 100, 'client_name' => 'Janis Kalnins'],
            json_decode((string) $requests[4]->getBody(), true)
        );
    }

    public function testAFullRefundSendsAnEmptyBody(): void
    {
        $history = [];
        $client = $this->client([new Response(200, [], '{"id":"refund-id"}')], $history);

        $client->refundPurchase('purchase-id');

        self::assertSame('', (string) $history[0]['request']->getBody());
    }

    public function testValidationErrorsAreFlattened(): void
    {
        $history = [];
        $client = $this->client([
            new Response(400, [], '{"purchase":{"products":[{"message":"Ensure this field has at least 1 elements.","code":"min_length"}]}}'),
        ], $history);

        try {
            $client->createPurchase([]);
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertSame('min_length', $exception->getKlixCode());
            self::assertSame('Ensure this field has at least 1 elements.', $exception->getMessage());
            self::assertSame(
                ['purchase.products' => [['message' => 'Ensure this field has at least 1 elements.', 'code' => 'min_length']]],
                $exception->getFieldErrors()
            );
        }
    }

    public function testAuthenticationErrorsAreFlattened(): void
    {
        $history = [];
        $client = $this->client([
            new Response(401, [], '{"__all__":[{"message":"Incorrect secret_key","code":"authentication_failed"}]}'),
        ], $history);

        $this->expectException(KlixApiException::class);
        $this->expectExceptionMessage('Incorrect secret_key');

        $client->getPurchase('purchase-id');
    }

    public function testNotFoundKeepsTheDetailMessage(): void
    {
        $history = [];
        $client = $this->client([new Response(404, [], '{"detail":"Not found."}')], $history);

        try {
            $client->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(404, $exception->getStatusCode());
            self::assertSame('Not found.', $exception->getMessage());
            self::assertSame([], $exception->getFieldErrors());
        }
    }

    public function testConnectionFailuresBecomeAKlixApiException(): void
    {
        $history = [];
        $client = $this->client([
            new ConnectException('Connection refused', new Request('GET', 'https://api.test/api/v1/purchases/x/')),
        ], $history);

        try {
            $client->getPurchase('x');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(0, $exception->getStatusCode());
            self::assertSame('connection_error', $exception->getKlixCode());
        }
    }

    /**
     * @param list<mixed> $responses
     * @param list<array{request: Request, response: mixed, options: array<string, mixed>}> $history
     */
    private function client(array $responses, array &$history): KlixSdkClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));

        return new KlixSdkClient('brand-1', 'secret-key', 'https://api.test/api/v1/', ['handler' => $stack]);
    }
}
