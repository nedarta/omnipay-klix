<?php

namespace Omnipay\Klix\Tests\Mock;

use Omnipay\Common\Http\ClientInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Records every call and replays queued responses or exceptions, so tests can
 * prove that the gateway uses the HTTP client Omnipay was given.
 */
final class RecordingHttpClient implements ClientInterface
{
    /**
     * @var list<array{method: string, uri: string, headers: array<string, string>, body: mixed, protocolVersion: string}>
     */
    public array $requests = [];

    /**
     * @var list<ResponseInterface|\Throwable>
     */
    private array $queue = [];

    public function queue(ResponseInterface|\Throwable $response): self
    {
        $this->queue[] = $response;

        return $this;
    }

    /**
     * @param string $method
     * @param string $uri
     * @param mixed $body
     * @return ResponseInterface
     */
    public function request($method, $uri, array $headers = [], $body = null, $protocolVersion = '1.1')
    {
        $this->requests[] = [
            'method' => (string) $method,
            'uri' => (string) $uri,
            'headers' => $headers,
            'body' => $body,
            'protocolVersion' => (string) $protocolVersion,
        ];

        $next = array_shift($this->queue);

        if ($next instanceof \Throwable) {
            throw $next;
        }

        if (!$next instanceof ResponseInterface) {
            throw new \LogicException('No response queued for the recording HTTP client');
        }

        return $next;
    }
}
