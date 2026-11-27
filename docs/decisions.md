# Design decisions

Phase 2 output. Each decision states the choice, the reason, and what was rejected.
Research basis: `docs/klix-notes.md`.

## D-01 Adapter boundary: plain arrays, SDK behind `KlixClientInterface`

**Decision.** Omnipay request classes never touch `Klix\*` types. They call
`Omnipay\Klix\Client\KlixClientInterface`, whose methods take and return plain arrays:

```php
createPurchase(array $payload): array
getPurchase(string $purchaseId): array
refundPurchase(string $purchaseId, ?int $amount = null, ?string $clientName = null): array
capturePurchase(string $purchaseId, ?int $amount = null): array
releasePurchase(string $purchaseId): array
cancelPurchase(string $purchaseId): array
```

The production implementation, `Client\KlixSdkClient`, uses `Klix\KlixApi` for base URL,
Bearer auth and Guzzle transport, and returns the decoded JSON untouched.

**Why.** The SDK models are lossy and partly wrong (see notes §1.4): `Purchase::$issued`
is an `int` so `"2026-11-27"` becomes `2026`; `refundPurchase()` decodes a `Payment` into
a `Purchase`; and fields such as `pending_redirect`, `metadata`, `state`, `category`
cannot be represented at all. Arrays avoid every one of those traps, keep the wire format
verifiable, and make the client mockable so unit tests never open a socket.

**Rejected.** (a) Using SDK models end to end — inherits D1/D2/D5. (b) Bypassing the SDK
and calling Guzzle directly — more code to maintain, and `AGENTS.md` explicitly prefers
wrapping the SDK. (c) Forking/patching the SDK — a maintenance liability.

**Note on reaching the SDK's transport.** `KlixApi::request()` is `protected`. A private
subclass in `Client\` widens it to call `request()` with a plain method, so the adapter
reuses the SDK's client instead of duplicating URL/auth logic. Nothing else from the SDK
is used at runtime, so an SDK upgrade cannot silently change our response handling.

## D-02 Errors: `KlixApiException` from the adapter, `ErrorResponse` from requests

**Decision.** The adapter catches `GuzzleHttp\Exception\GuzzleException`, parses the body,
and throws `Omnipay\Klix\Exception\KlixApiException` exposing:

- HTTP status (`404`, `400`, `401`, ...),
- a primary Klix `code` (`authentication_failed`, `min_length`, `purchase_refund_error`, ...),
- all messages,
- the field map (e.g. `['purchase.products' => ['min_length']]`).

Request classes catch it and return an `ErrorResponse` (`isSuccessful() === false`,
`getMessage()`, `getCode()`). Missing or invalid **caller** parameters still throw
`InvalidRequestException` before any HTTP call, per Omnipay convention.

**Why.** Klix error shapes are stable but nested (`{field: [{message, code}]}`,
`{__all__: [{...}]}` with an array — contrary to the OpenAPI example, `{detail}` for 404).
Flattening once in the adapter gives every response class one consistent source.
Guzzle exceptions also carry the request object, which holds the `Authorization` header,
so they must never be rethrown directly.

**Rejected.** Letting Guzzle exceptions escape (leaks auth material, gives no codes) or
returning a raw Guzzle response (leaks the SDK's transport into the public API).

## D-03 Amounts: pass through Omnipay minor units

**Decision.** `payment.total` is built from `getAmountInteger()` when there are no items.
With items, each Omnipay item price is major units, so it becomes
`(int) round($price * 10 ** $this->getCurrencyDecimalPlaces())`. `quantity` is sent as a
float, `discount` as `0`, `tax_percent` as `0` unless the caller supplies it.

**Why.** Klix and Omnipay both express amounts as the smallest indivisible unit for the
currency. A conversion layer would only introduce rounding bugs.

## D-04 Parameter mapping

| Omnipay | Klix |
|---|---|
| `brandId` (gateway) | `brand_id` |
| `amount` / `amountInteger` | `purchase.products[].price` |
| `currency` | `purchase.currency` (default `EUR`) |
| `description` | product name when no items are supplied |
| `transactionId` | `reference` (max 128) |
| `returnUrl` | `success_redirect` |
| `cancelUrl` | `cancel_redirect` |
| `notifyUrl` | `success_callback` |
| `failureUrl` (extension) | `failure_redirect`, falls back to `returnUrl` |
| `paymentMethod` | `payment_method_whitelist[]` (single value wrapped in an array) |
| `items` | `purchase.products[]` |
| `card->getEmail()` / `clientEmail` | `client.email` (required by Klix) |
| `language` | `purchase.language` |
| `skipCapture` | `skip_capture` |
| `clientIp` | not sent; Klix records the server IP |

**Why.** Omnipay has no failure-URL concept; defaulting `failure_redirect` to `returnUrl`
keeps the standard "return, then `completePurchase()` and inspect status" flow working,
while `failureUrl` lets callers separate the pages. `cancel_redirect` is never sent as an
empty string because the SDK serializes empty strings rather than dropping them.

## D-05 Package public API (v1)

Gateway factory methods:

| Method | Klix call | Notes |
|---|---|---|
| `purchase()` | `POST /purchases/` | returns a redirect response |
| `completePurchase()` | `GET /purchases/{id}/` | same body as fetch, different response semantics |
| `fetchTransaction()` | `GET /purchases/{id}/` | |
| `refund()` | `POST /purchases/{id}/refund/` | |
| `capture()` | `POST /purchases/{id}/capture/` | optional partial amount |
| `void()` | `POST /purchases/{id}/cancel/` | cancels an unpaid purchase |
| `release()` | `POST /purchases/{id}/release/` | releases funds held by `skipCapture` |
| `acceptNotification()` | none | verifies a callback/webhook body |

`supportsPurchase()`, `supportsCompletePurchase()`, `supportsFetchTransaction()`,
`supportsRefund()`, `supportsCapture()`, `supportsVoid()` and `supportsAcceptNotification()`
return `true` accordingly; `supportsAuthorize()` and `supportsCreateCard()` stay `false`.

**Why.** The user chose to include capture, void and release. `void()` and `release()` are
distinct operations in Klix (`cancel` vs `release`), so they get distinct requests rather
than overloading one.

## D-06 Signature verification: required `publicKey`

**Decision.** `acceptNotification()` requires a `publicKey` gateway/request parameter
containing the PEM. Missing body, missing `X-Signature` or missing key →
`InvalidRequestException`; a failed `openssl_verify` → `InvalidResponseException`.
The raw body comes from `$this->httpRequest->getContent()` and is passed to
`KlixApi::verify()` unchanged.

**Why.** Klix has two different key pairs (company callback key from `GET /public_key/`,
per-webhook key from `Webhook.public_key`), so the package cannot guess which one applies.
Making the key explicit avoids a network call per notification and documents the choice.

**Rejected.** Auto-fetching `GET /public_key/` (wrong key for webhooks, adds latency and a
failure mode), and trusting the payload without verification (Klix explicitly disclaims
responsibility for losses in that case).

## D-07 `testMode` is a stored no-op

**Decision.** `setTestMode()`/`getTestMode()` exist and round-trip, but never change the
endpoint or the request. README states that test vs live is decided by the credentials and
that sandbox purchases come back with `is_test: true`.

**Why.** Klix serves test and live from the same host; a flag cannot switch anything.
Keeping the parameter means the package behaves like every other Omnipay gateway and can
adopt a separate host later without an API change.

## D-08 PHP and tooling

- `php: >=8.0` — the floor imposed by both `klix/klix-sdk-php` 4.0 and `omnipay/common` 3.5.
- `omnipay/common: ^3.5`, `klix/klix-sdk-php: ^4.0`.
- Dev: PHPUnit `^9.6 || ^10.5 || ^11.0` (composer resolves per PHP version), PHPStan
  `^2.2`, PHP-CS-Fixer `^3`.
- CI matrix: PHP 8.0, 8.1, 8.2, 8.3, 8.4. On 8.0 composer resolves PHPUnit 9.6.
- `composer.lock` is committed (library, but reproducible CI matters more here); `vendor/`
  is ignored.

## D-09 Repository

`git init` in `omnipay-klix` so it is a standalone repository rather than an untracked
directory inside the parent `PhpstormProjects` repo. One feature per commit.
`tests/Mock/` fixtures are committed; no credentials are ever committed, including the
publicly documented Klix test secrets (README links to them instead).

## D-10 Refund response: two shapes, one response class

**Decision.** `RefundResponse::isSuccessful()` accepts a refund `Payment` whose `status` is
`success` / `succeeded` / `paid` (or absent) when `payment.payment_type === 'refund'`, and a
Purchase in `pending_refund`. `isPending()` is true for `pending_refund` and `pending`.

**Why.** The sandbox returns a Payment whose `status` is `"success"`, a field that is absent
from the OpenAPI Payment schema (observed, not documented). Keying success off `id` alone
would also accept unexpected error payloads, and keying it off the purchase statuses would
reject every successful refund.

## Open items carried into implementation

- Refund `client_name` is **not** required: a partial refund without it succeeded on the
  sandbox. The package still sends it when the caller supplies `clientName`.
- `purchase.pending_redirect` is not exposed in v1. A purchase that ends in
  `pending_execute` returns to `returnUrl`, and `completePurchase()` reports pending.
- Card payments, holds, partial captures, releases, refunds and a partially refunded purchase
  now have real fixtures. A real webhook delivery is still missing and needs a public callback
  URL; the signature verification is covered by Klix's signed example instead.
- `Gateway::setKlixClient()` was added beyond the original sketch so the transport can be
  injected in tests and by applications with their own HTTP stack.
