<?php

namespace Omnipay\Klix\Tests\Client;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Omnipay\Klix\Client\KlixClientInterface;
use Omnipay\Klix\Client\KlixSdkClient;
use Omnipay\Klix\Tests\Client\Contract\KlixClientContractTestCase;

final class KlixSdkClientContractTest extends KlixClientContractTestCase
{
    private MockHandler $handler;

    private KlixSdkClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->handler = new MockHandler([]);
        $this->client = new KlixSdkClient(
            'brand-1',
            'secret-key',
            'https://api.test/api/v1/',
            ['handler' => HandlerStack::create($this->handler)]
        );
    }

    protected function client(): KlixClientInterface
    {
        return $this->client;
    }

    protected function queueJson(int $status, string $body): void
    {
        $this->handler->append(new Response($status, [], $body));
    }

    protected function queueTransportFailure(): void
    {
        $this->handler->append(
            new ConnectException('Connection refused', new Request('GET', 'https://api.test/api/v1/purchases/x/'))
        );
    }
}
