<?php

namespace Omnipay\Klix\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\ItemBag;
use Omnipay\Common\Message\ResponseInterface;
use Omnipay\Klix\Exception\KlixApiException;

/**
 * Creates a Klix purchase and returns the hosted checkout URL.
 *
 * @method PurchaseResponse|ErrorResponse send()
 */
class PurchaseRequest extends AbstractRequest
{
    private const PRODUCT_NAME_MAX_LENGTH = 256;

    private const REFERENCE_MAX_LENGTH = 128;

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidRequestException
     */
    public function getData(): array
    {
        $this->requireParameter('brandId', 'brandId');
        $this->requireParameter('apiKey', 'apiKey');
        $this->validate('amount', 'currency', 'returnUrl');

        $returnUrl = (string) $this->getReturnUrl();
        $cancelUrl = $this->stringParameter('cancelUrl');

        $payload = [
            'brand_id' => $this->getBrandId(),
            'client' => $this->client(),
            'purchase' => [
                'currency' => $this->getCurrency(),
                'products' => $this->products(),
            ],
            'success_redirect' => $returnUrl,
            'failure_redirect' => $this->getFailureUrl() ?? $cancelUrl ?? $returnUrl,
            // Without this Klix shows its own "awaiting status" screen for
            // pending_execute purchases; sending the customer back lets
            // completePurchase() report the pending status instead.
            'pending_redirect' => $this->getPendingUrl() ?? $returnUrl,
        ];

        $pendingRedirectDelay = $this->getPendingRedirectDelay();
        if ($pendingRedirectDelay !== null) {
            if ($pendingRedirectDelay < 0 || $pendingRedirectDelay > 180) {
                throw new InvalidRequestException(
                    'The pendingRedirectDelay parameter must be between 0 and 180 seconds'
                );
            }
            $payload['pending_redirect_delay'] = $pendingRedirectDelay;
        }

        $reference = $this->stringParameter('transactionId');
        if ($reference !== null) {
            if (strlen($reference) > self::REFERENCE_MAX_LENGTH) {
                throw new InvalidRequestException(sprintf(
                    'The transactionId parameter must not be longer than %d characters',
                    self::REFERENCE_MAX_LENGTH
                ));
            }
            $payload['reference'] = $reference;
        }

        if ($cancelUrl !== null) {
            $payload['cancel_redirect'] = $cancelUrl;
        }

        $notifyUrl = $this->stringParameter('notifyUrl');
        if ($notifyUrl !== null) {
            $payload['success_callback'] = $notifyUrl;
        }

        $language = $this->stringParameter('language');
        if ($language !== null) {
            $payload['purchase']['language'] = $language;
        }

        $paymentMethod = $this->getPaymentMethod();
        if (is_string($paymentMethod) && $paymentMethod !== '') {
            $payload['payment_method_whitelist'] = [$paymentMethod];
        }

        if ($this->getSkipCapture()) {
            $payload['skip_capture'] = true;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function sendData($data): ResponseInterface
    {
        try {
            $response = $this->getKlixClient()->createPurchase($data);
        } catch (KlixApiException $exception) {
            return $this->response = $this->exceptionResponse($exception);
        }

        return $this->response = new PurchaseResponse($this, $response);
    }

    public function getFailureUrl(): ?string
    {
        return $this->stringParameter('failureUrl');
    }

    public function setFailureUrl(?string $value): self
    {
        return $this->setParameter('failureUrl', $value);
    }

    public function getPendingUrl(): ?string
    {
        return $this->stringParameter('pendingUrl');
    }

    public function setPendingUrl(?string $value): self
    {
        return $this->setParameter('pendingUrl', $value);
    }

    public function getPendingRedirectDelay(): ?int
    {
        $value = $this->getParameter('pendingRedirectDelay');

        return is_int($value) ? $value : null;
    }

    public function setPendingRedirectDelay(?int $value): self
    {
        return $this->setParameter('pendingRedirectDelay', $value);
    }

    public function getLanguage(): ?string
    {
        return $this->stringParameter('language');
    }

    public function setLanguage(?string $value): self
    {
        return $this->setParameter('language', $value);
    }

    public function getSkipCapture(): bool
    {
        return (bool) $this->getParameter('skipCapture');
    }

    public function setSkipCapture(bool $value): self
    {
        return $this->setParameter('skipCapture', $value);
    }

    public function setClientEmail(?string $value): self
    {
        return $this->setParameter('clientEmail', $value);
    }

    public function getClientEmail(): ?string
    {
        return $this->stringParameter('clientEmail');
    }

    public function setClientName(?string $value): self
    {
        return $this->setParameter('clientName', $value);
    }

    public function getClientName(): ?string
    {
        return $this->stringParameter('clientName');
    }

    /**
     * @return array<string, string>
     *
     * @throws InvalidRequestException
     */
    private function client(): array
    {
        $email = $this->getClientEmail();

        if ($email === null) {
            $card = $this->getCard();
            $email = $card !== null ? $card->getEmail() : null;
        }

        if ($email === null) {
            throw new InvalidRequestException(
                'The clientEmail parameter (or the card email) is required by Klix'
            );
        }

        $client = ['email' => $email];

        $name = $this->getClientName();
        if ($name !== null) {
            $client['full_name'] = $name;
        }

        return $client;
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws InvalidRequestException
     */
    private function products(): array
    {
        $items = $this->getItems();

        if (!$items instanceof ItemBag || count($items) === 0) {
            $name = $this->stringParameter('description') ?? 'Purchase';

            return [[
                'name' => $this->productName($name),
                'quantity' => 1,
                'price' => (int) $this->getAmountInteger(),
            ]];
        }

        $products = [];
        $itemsTotal = 0;

        foreach ($items as $item) {
            $name = $item->getName() !== '' ? $item->getName() : $item->getDescription();
            $price = $item->getPrice();

            if ($price === null || $price === '') {
                throw new InvalidRequestException(
                    'Every item must have a price when using the Klix gateway'
                );
            }

            $quantity = $item->getQuantity();
            $quantity = ($quantity === null || $quantity === '') ? '1' : (string) $quantity;

            $unitPrice = $this->toMinorUnits($price);
            $lineTotal = $this->lineTotal($unitPrice, $this->toScaledQuantity($quantity));

            if ($lineTotal > PHP_INT_MAX - $itemsTotal) {
                throw new InvalidRequestException('The items total is too large');
            }

            $itemsTotal += $lineTotal;

            $products[] = [
                'name' => $this->productName($name),
                'quantity' => (float) $quantity,
                'price' => $unitPrice,
            ];
        }

        $amount = $this->getAmountInteger();

        if ($amount !== null && $itemsTotal !== $amount) {
            throw new InvalidRequestException(sprintf(
                'The items total %d minor units does not match the amount %d minor units',
                $itemsTotal,
                $amount
            ));
        }

        return $products;
    }

    /**
     * @throws InvalidRequestException
     */
    private function productName(string $name): string
    {
        if ($name === '') {
            throw new InvalidRequestException('A product name is required by Klix');
        }

        if (strlen($name) > self::PRODUCT_NAME_MAX_LENGTH) {
            throw new InvalidRequestException(sprintf(
                'Product names must not be longer than %d characters',
                self::PRODUCT_NAME_MAX_LENGTH
            ));
        }

        return $name;
    }
}
