<?php

namespace Omnipay\Klix\Tests\Client;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Omnipay\Common\Http\Exception\NetworkException;
use Omnipay\Klix\Client\HttpClient;
use Omnipay\Klix\Client\KlixClientInterface;
use Omnipay\Klix\Tests\Client\Contract\KlixClientContractTestCase;
use Omnipay\Klix\Tests\Mock\RecordingHttpClient;

final class HttpClientContractTest extends KlixClientContractTestCase
{
    private RecordingHttpClient $http;

    private HttpClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new RecordingHttpClient();
        $this->client = new HttpClient($this->http, 'secret-key', 'https://api.test/api/v1/');
    }

    protected function client(): KlixClientInterface
    {
        return $this->client;
    }

    protected function queueJson(int $status, string $body): void
    {
        $this->http->queue(new Response($status, [], $body));
    }

    protected function queueTransportFailure(): void
    {
        $this->http->queue(
            new NetworkException('Connection refused', new Request('GET', 'https://api.test/api/v1/purchases/x/'))
        );
    }
}
