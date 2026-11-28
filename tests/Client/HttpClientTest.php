<?php

namespace Omnipay\Klix\Tests\Client;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Omnipay\Common\Http\Exception\NetworkException;
use Omnipay\Klix\Client\HttpClient;
use Omnipay\Klix\Exception\KlixApiException;
use Omnipay\Klix\Tests\Mock\RecordingHttpClient;
use Omnipay\Klix\Tests\TestCase;

final class HttpClientTest extends TestCase
{
    public function testItSendsAnAuthenticatedJsonRequestAndReturnsTheDecodedBody(): void
    {
        $http = (new RecordingHttpClient())
            ->queue(new Response(201, [], $this->fixtureRaw('purchase-created.json')));

        $result = $this->client($http)->createPurchase([
            'brand_id' => 'brand-1',
            'purchase' => ['products' => []],
        ]);

        self::assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $result['id']);

        self::assertCount(1, $http->requests);
        $request = $http->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('https://api.test/api/v1/purchases/', $request['uri']);
        self::assertSame('Bearer secret-key', $request['headers']['Authorization']);
        self::assertSame('application/json', $request['headers']['Accept']);
        self::assertSame('application/json', $request['headers']['Content-Type']);
        self::assertSame(
            ['brand_id' => 'brand-1', 'purchase' => ['products' => []]],
            json_decode((string) $request['body'], true)
        );
    }

    public function testItBuildsTheDocumentedEndpointPaths(): void
    {
        $http = (new RecordingHttpClient())
            ->queue(new Response(200, [], '{"id":"purchase-id"}'))
            ->queue(new Response(200, [], '{"id":"purchase-id"}'))
            ->queue(new Response(200, [], '{"id":"purchase-id"}'))
            ->queue(new Response(200, [], '{"id":"purchase-id"}'))
            ->queue(new Response(200, [], '{"id":"refund-id"}'));

        $client = $this->client($http);
        $client->getPurchase('purchase-id');
        $client->capturePurchase('purchase-id', 250);
        $client->cancelPurchase('purchase-id');
        $client->releasePurchase('purchase-id');
        $client->refundPurchase('purchase-id', 100, 'Janis Kalnins');

        self::assertSame([
            'https://api.test/api/v1/purchases/purchase-id/',
            'https://api.test/api/v1/purchases/purchase-id/capture/',
            'https://api.test/api/v1/purchases/purchase-id/cancel/',
            'https://api.test/api/v1/purchases/purchase-id/release/',
            'https://api.test/api/v1/purchases/purchase-id/refund/',
        ], array_map(static fn (array $request): string => $request['uri'], $http->requests));

        self::assertSame(['amount' => 250], json_decode((string) $http->requests[1]['body'], true));
        self::assertSame(
            ['amount' => 100, 'client_name' => 'Janis Kalnins'],
            json_decode((string) $http->requests[4]['body'], true)
        );
    }

    public function testAFullRefundSendsNoBodyAndNoContentType(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(200, [], '{"id":"refund-id"}'));

        $this->client($http)->refundPurchase('purchase-id');

        self::assertNull($http->requests[0]['body']);
        self::assertArrayNotHasKey('Content-Type', $http->requests[0]['headers']);
    }

    public function testAnEmptyApiKeySendsNoAuthorizationHeader(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(200, [], '{}'));

        (new HttpClient($http, '', 'https://api.test/api/v1/'))->getPurchase('purchase-id');

        self::assertArrayNotHasKey('Authorization', $http->requests[0]['headers']);
    }

    public function testABaseUrlWithoutTrailingSlashIsJoinedCorrectly(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(200, [], '{}'));

        (new HttpClient($http, 'secret-key', 'https://api.test/api/v1'))->getPurchase('purchase-id');

        self::assertSame('https://api.test/api/v1/purchases/purchase-id/', $http->requests[0]['uri']);
    }

    public function testValidationErrorsAreFlattened(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(
            400,
            [],
            '{"purchase":{"products":[{"message":"Ensure this field has at least 1 elements.","code":"min_length"}]}}'
        ));

        try {
            $this->client($http)->createPurchase([]);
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

    public function testAuthenticationErrorsKeepTheDetailAndCode(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(
            401,
            [],
            '{"__all__":[{"message":"Incorrect secret_key","code":"authentication_failed"}]}'
        ));

        try {
            $this->client($http)->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(401, $exception->getStatusCode());
            self::assertSame('authentication_failed', $exception->getKlixCode());
            self::assertSame('Incorrect secret_key', $exception->getMessage());
        }
    }

    public function testNotFoundKeepsTheDetailMessage(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(404, [], '{"detail":"Not found."}'));

        try {
            $this->client($http)->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(404, $exception->getStatusCode());
            self::assertSame('Not found.', $exception->getMessage());
            self::assertSame([], $exception->getFieldErrors());
        }
    }

    public function testAnErrorBodyThatIsNotJsonFallsBackToTheStatusMessage(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(502, [], '<html>Bad gateway</html>'));

        try {
            $this->client($http)->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(502, $exception->getStatusCode());
            self::assertSame('http_error', $exception->getKlixCode());
            self::assertSame('Klix API request failed with HTTP status 502.', $exception->getMessage());
        }
    }

    public function testTransportFailuresBecomeASanitizedConnectionError(): void
    {
        $http = (new RecordingHttpClient())->queue(
            new NetworkException('Connection refused', new Request('POST', 'https://api.test/api/v1/purchases/'))
        );

        try {
            $this->client($http)->createPurchase(['brand_id' => 'brand-1']);
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(0, $exception->getStatusCode());
            self::assertSame('connection_error', $exception->getKlixCode());
            self::assertSame('Could not connect to the Klix API.', $exception->getMessage());

            $previous = $exception->getPrevious();
            self::assertInstanceOf(\RuntimeException::class, $previous);
            self::assertStringContainsString('NetworkException', (string) $previous->getMessage());
            self::assertFalse(method_exists($previous, 'getRequest'));
            self::assertStringNotContainsString('Bearer secret-key', serialize($exception));
        }
    }

    public function testAnEmptyResponseBecomesAnEmptyArray(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(204, [], ''));

        self::assertSame([], $this->client($http)->getPurchase('purchase-id'));
    }

    public function testInvalidJsonIsAnInvalidResponseError(): void
    {
        $http = (new RecordingHttpClient())->queue(new Response(200, [], '<html>gateway error</html>'));

        try {
            $this->client($http)->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame('invalid_response', $exception->getKlixCode());
        }
    }

    private function client(RecordingHttpClient $http): HttpClient
    {
        return new HttpClient($http, 'secret-key', 'https://api.test/api/v1/');
    }
}
