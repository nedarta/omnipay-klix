<?php

namespace Omnipay\Klix\Tests\Client;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Omnipay\Klix\Client\KlixSdkClient;
use Omnipay\Klix\Exception\KlixApiException;
use Omnipay\Klix\Tests\TestCase;

/**
 * The exception must stay useful without ever carrying the HTTP request, the
 * Authorization header or request bodies.
 */
final class ExceptionSecurityTest extends TestCase
{
    private const API_KEY = 'SUPER-SECRET-KEY-9f3c';

    private const CUSTOMER_EMAIL = 'sensitive-customer@example.com';

    private ?string $previousIgnoreArgs = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Prove the guarantee even when PHP is configured to keep arguments.
        $this->previousIgnoreArgs = ini_set('zend.exception_ignore_args', '0') ?: null;
    }

    protected function tearDown(): void
    {
        if ($this->previousIgnoreArgs !== null) {
            ini_set('zend.exception_ignore_args', $this->previousIgnoreArgs);
        }

        parent::tearDown();
    }

    public function testAuthenticationFailuresKeepDiagnosticsButNotTheApiKey(): void
    {
        $client = $this->client([
            new Response(401, [], '{"__all__":[{"message":"Incorrect secret_key","code":"authentication_failed"}]}'),
        ]);

        try {
            $client->createPurchase([
                'brand_id' => 'brand-1',
                'client' => ['email' => self::CUSTOMER_EMAIL],
            ]);
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(401, $exception->getStatusCode());
            self::assertSame('authentication_failed', $exception->getKlixCode());
            self::assertSame('Incorrect secret_key', $exception->getMessage());

            $this->assertChainIsSanitized($exception);

            $previous = $exception->getPrevious();
            self::assertInstanceOf(\RuntimeException::class, $previous);
            self::assertStringContainsString('ClientException', (string) $previous->getMessage());
        }
    }

    public function testConnectionFailuresKeepDiagnosticsButNotTheApiKey(): void
    {
        $client = $this->client([
            new ConnectException('Connection refused', new Request('GET', 'https://api.test/api/v1/purchases/x/')),
        ]);

        try {
            $client->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame(0, $exception->getStatusCode());
            self::assertSame('connection_error', $exception->getKlixCode());
            self::assertSame('Could not connect to the Klix API.', $exception->getMessage());

            $this->assertChainIsSanitized($exception);

            $previous = $exception->getPrevious();
            self::assertInstanceOf(\RuntimeException::class, $previous);
            self::assertStringContainsString('ConnectException', (string) $previous->getMessage());
            self::assertStringContainsString('Connection refused', (string) $previous->getMessage());
        }
    }

    public function testInvalidJsonResponsesDoNotCarryTheRequest(): void
    {
        $client = $this->client([new Response(200, [], '<html>not json</html>')]);

        try {
            $client->getPurchase('purchase-id');
            self::fail('Expected a KlixApiException');
        } catch (KlixApiException $exception) {
            self::assertSame('invalid_response', $exception->getKlixCode());
            $this->assertChainIsSanitized($exception);
        }
    }

    /**
     * @param list<mixed> $responses
     */
    private function client(array $responses): KlixSdkClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));

        return new KlixSdkClient('brand-1', self::API_KEY, 'https://api.test/api/v1/', ['handler' => $stack]);
    }

    private function assertChainIsSanitized(KlixApiException $exception): void
    {
        $secrets = [self::API_KEY, 'Bearer', self::CUSTOMER_EMAIL];

        $serialized = serialize($exception);
        $trace = json_encode($exception->getTrace()) ?: '';
        $string = (string) $exception;

        foreach ($secrets as $secret) {
            self::assertStringNotContainsString($secret, $serialized, 'Serialized exception leaks a secret');
            self::assertStringNotContainsString($secret, $trace, 'Exception trace leaks a secret');
            self::assertStringNotContainsString($secret, $string, 'Stringified exception leaks a secret');
        }

        $previous = $exception->getPrevious();
        while ($previous !== null) {
            self::assertNotInstanceOf(GuzzleException::class, $previous);
            self::assertFalse(method_exists($previous, 'getRequest'));
            self::assertFalse(method_exists($previous, 'getResponse'));

            $previous = $previous->getPrevious();
        }
    }
}
