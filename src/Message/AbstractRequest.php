<?php

namespace Omnipay\Klix\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Message\AbstractRequest as CommonAbstractRequest;
use Omnipay\Klix\Client\KlixClientInterface;
use Omnipay\Klix\Client\KlixSdkClient;
use Omnipay\Klix\Client\RawKlixApi;
use Omnipay\Klix\Exception\KlixApiException;

abstract class AbstractRequest extends CommonAbstractRequest
{
    public function getBrandId(): ?string
    {
        return $this->stringParameter('brandId');
    }

    public function setBrandId(?string $value): self
    {
        return $this->setParameter('brandId', $value);
    }

    public function getApiKey(): ?string
    {
        return $this->stringParameter('apiKey');
    }

    public function setApiKey(?string $value): self
    {
        return $this->setParameter('apiKey', $value);
    }

    public function getEndpoint(): string
    {
        return $this->stringParameter('endpoint') ?? RawKlixApi::DEFAULT_BASE;
    }

    public function setEndpoint(?string $value): self
    {
        return $this->setParameter('endpoint', $value);
    }

    public function setKlixClient(KlixClientInterface $client): self
    {
        return $this->setParameter('klixClient', $client);
    }

    /**
     * @throws InvalidRequestException When the gateway has no credentials.
     */
    public function getKlixClient(): KlixClientInterface
    {
        $client = $this->getParameter('klixClient');

        if ($client instanceof KlixClientInterface) {
            return $client;
        }

        return new KlixSdkClient(
            $this->requireParameter('brandId'),
            $this->requireParameter('apiKey'),
            $this->getEndpoint()
        );
    }

    /**
     * @throws InvalidRequestException
     */
    protected function requireParameter(string $parameter, ?string $label = null): string
    {
        $value = $this->stringParameter($parameter);

        if ($value === null) {
            throw new InvalidRequestException(
                sprintf('The %s parameter is required', $label ?? $parameter)
            );
        }

        return $value;
    }

    protected function stringParameter(string $parameter): ?string
    {
        $value = $this->getParameter($parameter);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Convert a major-unit amount (as Omnipay stores item prices) to the minor
     * units Klix expects.
     */
    protected function toMinorUnits(string $amount): int
    {
        return (int) round(((float) $amount) * (10 ** $this->getCurrencyDecimalPlaces()));
    }

    /**
     * @param array<string, mixed> $fieldErrors
     */
    protected function errorResponse(string $message, string $code, int $statusCode, array $fieldErrors = []): ErrorResponse
    {
        return new ErrorResponse($this, [
            'message' => $message,
            'code' => $code,
            'status_code' => $statusCode,
            'field_errors' => $fieldErrors,
        ]);
    }

    protected function exceptionResponse(KlixApiException $exception): ErrorResponse
    {
        return $this->errorResponse(
            $exception->getMessage(),
            $exception->getKlixCode(),
            $exception->getStatusCode(),
            $exception->getFieldErrors()
        );
    }
}
