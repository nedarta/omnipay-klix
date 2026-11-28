<?php

namespace Omnipay\Klix\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Message\AbstractRequest as CommonAbstractRequest;
use Omnipay\Klix\Client\HttpClient;
use Omnipay\Klix\Client\KlixClientInterface;
use Omnipay\Klix\Exception\KlixApiException;

abstract class AbstractRequest extends CommonAbstractRequest
{
    private ?KlixClientInterface $resolvedClient = null;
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
        return $this->stringParameter('endpoint') ?? KlixClientInterface::DEFAULT_BASE;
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
     * The gateway's own HTTP client, unless a client was injected.
     *
     * @throws InvalidRequestException When the gateway has no API key.
     */
    public function getKlixClient(): KlixClientInterface
    {
        $client = $this->getParameter('klixClient');

        if ($client instanceof KlixClientInterface) {
            return $client;
        }

        return $this->resolvedClient ??= new HttpClient(
            $this->httpClient,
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
     * Fractional quantities are supported by Klix; six decimal places is more
     * than the four Klix itself stores and keeps the arithmetic deterministic.
     */
    protected const QUANTITY_SCALE = 1000000;

    /**
     * Convert a major-unit amount (as Omnipay stores item prices) to the minor
     * units Klix expects, using exact decimal parsing rather than floats.
     *
     * Digits beyond the currency's precision are rounded half-up.
     *
     * @throws InvalidRequestException When the value is not a non-negative decimal.
     */
    protected function toMinorUnits(string $amount): int
    {
        return $this->parseDecimal($amount, $this->getCurrencyDecimalPlaces(), 'item price');
    }

    /**
     * Parse a decimal quantity into an integer scaled by {@see QUANTITY_SCALE}.
     *
     * @throws InvalidRequestException When the value is not a positive decimal.
     */
    protected function toScaledQuantity(string $quantity): int
    {
        $scaled = $this->parseDecimal($quantity, 6, 'item quantity');

        if ($scaled <= 0) {
            throw new InvalidRequestException('Item quantities must be greater than zero');
        }

        return $scaled;
    }

    /**
     * Multiply an integer minor-unit price by a scaled quantity and round the
     * result half-up to a whole minor unit.
     *
     * Whole units use integer arithmetic. The sub-unit fraction is rounded with
     * a double, which is exact for integers below 2^53 and keeps ordinary
     * prices working on 32-bit PHP builds (where scaling everything by
     * {@see QUANTITY_SCALE} would overflow).
     *
     * @throws InvalidRequestException When the multiplication would overflow.
     */
    protected function lineTotal(int $unitPrice, int $scaledQuantity): int
    {
        $whole = intdiv($scaledQuantity, self::QUANTITY_SCALE);
        $remainder = $scaledQuantity % self::QUANTITY_SCALE;

        if ($whole > 0 && $unitPrice > intdiv(PHP_INT_MAX, $whole)) {
            throw new InvalidRequestException('The item price and quantity are too large');
        }

        $total = $unitPrice * $whole;

        if ($remainder === 0) {
            return $total;
        }

        $fraction = (int) round($unitPrice * ($remainder / self::QUANTITY_SCALE));

        if ($fraction > PHP_INT_MAX - $total) {
            throw new InvalidRequestException('The item price and quantity are too large');
        }

        return $total + $fraction;
    }

    /**
     * @throws InvalidRequestException
     */
    private function parseDecimal(string $value, int $scale, string $label): int
    {
        $value = trim($value);

        if (!preg_match('/^(\d+)(?:\.(\d+))?$/', $value, $matches)) {
            throw new InvalidRequestException(sprintf(
                'The %s must be a non-negative decimal number, "%s" given',
                $label,
                $value
            ));
        }

        $units = (int) $matches[1];
        $fraction = $matches[2] ?? '';
        $factor = (int) (10 ** $scale);
        $maxUnits = intdiv(PHP_INT_MAX - ($factor - 1), $factor);

        if ($units > $maxUnits) {
            throw new InvalidRequestException(sprintf('The %s is too large', $label));
        }

        if (strlen($fraction) > $scale) {
            $roundingDigit = (int) substr($fraction, $scale, 1);
            $fraction = substr($fraction, 0, $scale);
            $fractionValue = $fraction === '' ? 0 : (int) $fraction;

            if ($roundingDigit >= 5) {
                $fractionValue++;
                if ($fractionValue >= $factor) {
                    if ($units >= $maxUnits) {
                        throw new InvalidRequestException(sprintf('The %s is too large', $label));
                    }
                    $units++;
                    $fractionValue = 0;
                }
            }

            return $units * $factor + $fractionValue;
        }

        $fraction = str_pad($fraction, $scale, '0');

        return $units * $factor + ($fraction === '' ? 0 : (int) $fraction);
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
