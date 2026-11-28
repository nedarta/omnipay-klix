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

When items are supplied, the sum of `unit price x quantity` must equal `getAmountInteger()`.
A mismatch throws `InvalidRequestException` instead of letting Klix charge a different total
than the application thinks it is charging.

**Why.** Klix and Omnipay both express amounts as the smallest indivisible unit for the
currency. A conversion layer would only introduce rounding bugs, and Klix computes
`purchase.total` from the products it receives, so a mismatch would silently change the
amount.

## D-04 Parameter mapping

| Omnipay | Klix |
|---|---|
| `brandId` (gateway) | `brand_id` |
| `amount` / `amountInteger` | `purchase.products[].price` |
| `currency` | `purchase.currency` (default `EUR`) |
| `description` | product name when no items are supplied |
| `transactionId` | `reference` (max 128) |
| `returnUrl` | `success_redirect` **and** `pending_redirect` |
| `cancelUrl` | `cancel_redirect` |
| `notifyUrl` | `success_callback` |
| `failureUrl` (extension) | `failure_redirect`, falling back to `cancelUrl`, then `returnUrl` |
| `pendingUrl` (extension) | `pending_redirect`, defaults to `returnUrl` |
| `pendingRedirectDelay` (extension) | `pending_redirect_delay`, 0–180 seconds |
| `paymentMethod` | `payment_method_whitelist[]` (single value wrapped in an array) |
| `items` | `purchase.products[]` |
| `card->getEmail()` / `clientEmail` | `client.email` (required by Klix) |
| `language` | `purchase.language` |
| `skipCapture` | `skip_capture` |
| `clientIp` | not sent; Klix records the server IP |

**Why.** `success_redirect` and `pending_redirect` both point at the return handler so the
standard Omnipay flow works even when a payment settles asynchronously; without
`pending_redirect`, Klix shows its own "awaiting status" screen and the customer may never
reach `completePurchase()`. `cancelUrl` is a distinct Klix concept (the "return to seller"
button) and must not be reused as `failure_redirect` when it can be avoided; a failed payment
falls back to it only when the caller supplies neither `failureUrl` nor anything better.
`cancel_redirect` is never sent as an empty string because the SDK's models do not drop
empty strings.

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

**Why.** The owner chose to include capture, void and release. A later review suggested
deferring them to v0.2 because `skip_capture` adds the `hold` and `preauthorized` states; the
counter-argument is that all three were already implemented, tested against real sandbox
holds/captures/releases, and removing working, verified paths would be a regression. They stay
in v1, and `void()` and `release()` remain distinct because Klix treats them as distinct
operations.

## D-06 Signature verification: required `publicKey`

**Decision.** `acceptNotification()` requires a `publicKey` gateway/request parameter
containing the PEM. Missing body, missing `X-Signature` or missing key →
`InvalidRequestException`; a failed `openssl_verify` → `InvalidResponseException`.
The raw body comes from `$this->httpRequest->getContent()` and is passed to
`KlixApi::verify()` unchanged. That helper accepts only `openssl_verify(...) === 1`, so the
`-1` error return is not mistaken for success. Literal `\n` sequences in the configured key
(copied from JSON or a config file) are normalized to real newlines first.

**Why.** Klix has two different key pairs (company callback key from `GET /public_key/`,
per-webhook key from `Webhook.public_key`), so the package cannot guess which one applies.
Making the key explicit avoids a network call per notification and documents the choice. The
normalization removes the most common integration failure without weakening verification.

**Rejected.** Auto-fetching `GET /public_key/` (wrong key for webhooks, adds latency and a
failure mode), and trusting the payload without verification (Klix explicitly disclaims
responsibility for losses in that case).

## D-07 `testMode` is a stored no-op

**Decision.** `setTestMode()`/`getTestMode()` exist and round-trip, but never change the
endpoint or the request, and the package does **not** reject responses whose `is_test` is
`false`. README states that test vs live is decided by the credentials.

**Why.** Klix serves test and live from the same host; a flag cannot switch anything.
Keeping the parameter means the package behaves like every other Omnipay gateway and can
adopt a separate host later without an API change. A guard based on `is_test` was considered
and rejected: Klix's own full-flow test brand returns `is_test: false`, so the guard would
block legitimate sandbox runs.

## D-11 Status semantics: failed is not cancelled

**Decision.** `isCancelled()` is true only for `cancelled` and `expired`. `error` maps to a
new gateway-specific `isFailed()`, and `pending_*`, `hold`, `created`, `sent`, `viewed`,
`preauthorized` and `overdue` are `isPending()`. `released`, `refunded` and `chargeback` are
none of the three; callers read `getStatus()`.

**Why.** Omnipay has no `isFailed()`, but mapping a decline to `isCancelled()` hides the
distinction between "the customer walked away" and "the payment was refused". The extra
accessor costs nothing and keeps the three standard answers honest.

## D-08 PHP and tooling

- `php: >=8.0` — the floor imposed by both `klix/klix-sdk-php` 4.0 and `omnipay/common` 3.5.
- `omnipay/common: ^3.5`, `klix/klix-sdk-php: ^4.0`.
- Dev: PHPUnit `^9.6 || ^10.5 || ^11.0` (composer resolves per PHP version), PHPStan
  `^2.2`, PHP-CS-Fixer `^3`.
- CI matrix: PHP 8.0, 8.1, 8.2, 8.3, 8.4. On 8.0 composer resolves PHPUnit 9.6.
- `composer.lock` is **not** committed (and is ignored); `vendor/` is ignored. CI resolves
  dependencies per matrix with `composer update`, because a lock generated on a newer PHP
  pins packages (PHPUnit 11, `moneyphp/money` 4.10, `symfony/http-foundation` 8.1) that
  require 8.2+/8.4 while the package supports 8.0. A dedicated `lowest` job runs PHP 8.0
  with `--prefer-lowest --prefer-stable`. The suite passes on PHPUnit 9.6 and 11.

## D-09 Repository

`git init` in `omnipay-klix` so it is a standalone repository rather than an untracked
directory inside the parent `PhpstormProjects` repo. One feature per commit.
`tests/Mock/` fixtures are committed; no credentials are ever committed, including the
publicly documented Klix test secrets (README links to them instead).

## D-10 Refund response: acceptance is not settlement

**Decision.** `RefundResponse` separates the two questions:

- `isSuccessful()` — Klix accepted the refund request. True for a refund Payment with
  `success` / `succeeded` / `paid` / `pending` / no status, and for a Purchase in
  `pending_refund` or `refunded`.
- `isPending()` — not finished: `pending_refund` or `pending`.
- `isSettled()` — the money moved: `success` / `succeeded` / `paid` on a Payment, or a
  Purchase in `refunded`. A Payment without a status is accepted but not settled.

**Why.** Omnipay's `isSuccessful()` convention answers "did the gateway accept the
operation", not "did settlement finish". Klix's truthful answer for a queued refund is
`pending_refund`, and collapsing that into failure would make callers retry a refund that
is already in flight. Adding `isSettled()` keeps the standard accessor honest while giving
ledger code an unambiguous signal. `pending` previously counted as unsuccessful; treating
it as accepted-but-pending makes it consistent with `pending_refund`.

**Backward compatibility.** `isSuccessful()` remains true for every shape it accepted
before (`success`, `succeeded`, `paid`, no status, `pending_refund`); the only change is
that `pending` and `refunded` are now also accepted, and `isSettled()` is new.

## D-12 Exception security: no request, no trace arguments

**Decision.** Transport failures are converted to `KlixApiException` without retaining the
transport exception (Guzzle, or Omnipay's PSR-18 wrapper). `getPrevious()` is a plain
`RuntimeException` carrying only the transport class and message. The Authorization header
is installed as a client default rather than per-request options, and exceptions are built
with `zend.exception_ignore_args` temporarily enabled, so request payloads cannot leak
through `getTrace()`.

**Why.** A `GuzzleHttp\Exception\RequestException` keeps the PSR-7 request, and
`getRequest()->getHeaderLine('Authorization')` exposes the API key. Serializing the
exception exposed it too (confirmed before the fix). Exception traces also include method
arguments by default, which would carry customer payloads. The sanitized previous exception
keeps the diagnostic value (class and transport message), while status, Klix code and field
errors stay on `KlixApiException`.

## D-13 Monetary arithmetic: decimal strings, integer minor units

**Decision.** Item prices are parsed as decimal strings into integer minor units;
quantities are parsed into integers scaled by 1,000,000. Each line is
`round(price x quantity)` half-up, lines are summed as integers, and the total must equal
`amount`. Quantities must be positive decimal numbers; scientific notation, zero and
negative values are rejected. Conversion precision still comes from the currency
(`getCurrencyDecimalPlaces()`), so JPY=0, EUR=2, KWD=3.

**Why.** Accumulating `float` prices and quantities risks drifting totals and depends on
binary rounding. Integer arithmetic makes the comparison with `amount` exact and the
rounding rule explicit. Klix computes `purchase.total` from the products it receives, so a
mismatch would silently charge a different amount than the application expects. Whole
quantities are multiplied in integers; only the sub-unit fraction uses a double (exact
below 2^53), because scaling everything by 1,000,000 overflowed ordinary prices on 32-bit
PHP builds.

**Limit of the evidence.** Klix's own rounding for fractional quantities was not observed:
the sandbox fixtures used integer quantities. Half-up per line is the gateway's
reconciliation rule; if Klix's server-side total ever differs for a fractional quantity, the
safe behaviour is to refuse the purchase rather than assume the two roundings match.

## D-14 Capabilities: release has no Omnipay flag

**Decision.** `purchase`, `completePurchase`, `fetchTransaction`, `refund`, `capture`,
`void` and `acceptNotification` are advertised through their `supports*()` methods.
`release()` is implemented but not advertised, because Omnipay's `AbstractGateway` has no
`supportsRelease()` method.

**Why.** Adding a `supportsRelease()` method would invent an API that Omnipay itself does
not define, and no caller could rely on it through the common interface. The operation is
still documented and tested.

## D-15 Notifications: only received money is `STATUS_COMPLETED`

**Decision.** `purchase.paid` and `purchase.captured` map to `STATUS_COMPLETED`.
Payment reversal events (`payment.refunded`, `payment.charged_back`,
`payment.chargeback_reversed`) map to `STATUS_PENDING`, never completed or failed.
Payment-failure events keep mapping to `STATUS_FAILED`. Callers branch on
`getEventType()` when they need the exact event.

**Why.** Omnipay has only completed/pending/failed. A refund is final but is not a
payment, so `completed` would make `isSuccessful()` true and invite fulfilment on a
refund; `failed` would misreport a payment that succeeded and was later returned.
Pending is the least misleading of the three: it implies "do not fulfil", which is
the safe outcome for every reversal. The event type carries the precise meaning.

**Behaviour change.** Before this, `payment.refunded` and
`payment.chargeback_reversed` were completed, and `payment.charged_back` was failed.
The package was not on Packagist yet when this was chosen, which made it the
cheapest point to correct.

## D-16 Transport: Omnipay's HTTP client by default, SDK optional

**Decision.** `Client\HttpClient` implements `KlixClientInterface` over
`Omnipay\Common\Http\ClientInterface`, so the gateway uses `$httpClient` like every
other Omnipay gateway. `klix/klix-sdk-php` moves from `require` to `suggest` (and
`require-dev`, so the adapter is still tested); `KlixSdkClient` stays as an opt-in
adapter. Signature verification no longer calls the SDK. Error construction is shared
by every transport through `Client\ErrorFactory`.

**Why.** Ignoring `$httpClient` broke Omnipay conventions silently: mock-response
testing, and a PSR-18/Guzzle client injected through `Omnipay::create()`, had no
effect. It also made two SDK internals part of the runtime contract. The SDK is still
useful as a transport, so it remains available without being mandatory.

**Trade-off.** Two transports to keep in sync. The SDK adapter is still coupled to
`KlixApi` as a parent and its protected `$client`; `RawKlixApiCompatibilityTest`
fails loudly when an SDK upgrade changes either. Both paths share the error mapping
and run the same contract test suite.

## D-17 Notifications: accept either the webhook key or the company key

**Decision.** `webhookPublicKey` holds the PEM of the webhook pointed at the
endpoint; `publicKey` stays the company key used by `success_callback`. A delivery
is verified against every configured key and accepted when one matches.

**Why.** The two mechanisms use different keys, so a single `publicKey` forced a
merchant to swap keys per delivery or run two gateway instances. Both keys belong to
the merchant's own brand, and a valid signature over the raw body is still required
for either, so trying both adds no trust assumptions.

## D-18 Notifications: named reversal helpers

**Decision.** `NotificationResponse` exposes `isRefund()`, `isChargeback()` and
`isChargebackReversed()`; `NotificationRequest` delegates to them. The status
mapping stays as D-15 defines it.

**Why.** With reversals reported as `STATUS_PENDING`, a handler had to know to
compare `getEventType()` against three strings to avoid treating a refund as a
pending payment. Named helpers make the safe branch the obvious one without
changing the documented status contract.

## D-19 Line totals: integer half-up, no floats

**Decision.** A line total is computed entirely with integers. The sub-unit part of a
fractional quantity is multiplied in base-1000 digits, keeping every intermediate
below 1000^3, and half-up rounding adds half the divisor before the integer division.
An overflow still throws `InvalidRequestException`.

**Why.** The previous code rounded `unitPrice * remainder / QUANTITY_SCALE` with
`round()` on a double. It was exact for ordinary amounts, but it relied on binary
floating point in a money path, and fractional quantities have not been observed
against the sandbox. The integer form is deterministic on 64- and 32-bit PHP and can
be checked by hand.

## Open items

- Refund `client_name` is **not** required: refunds with and without it both succeeded on the
  sandbox. The package sends it only when the caller supplies `clientName`.
- `pending_redirect` defaults to `returnUrl` (overridable with `pendingUrl`), so a
  `pending_execute` purchase comes back to the return handler instead of Klix's waiting
  screen. `pendingRedirectDelay` is exposed and validated to 0–180. The state itself was not
  reproduced (needs a slow bank/PIS sandbox), so this path is unit-tested only.
- Card payments, holds, partial captures, releases, refunds and a partially refunded purchase
  have real fixtures. Real sandbox deliveries were also verified on 2026-11-27: `purchase.paid`
  as both `success_callback` and webhook, and `payment.refunded` as a webhook, each with the
  expected key. No raw signed body is committed (it embeds the caller IP); the payload shapes
  stay covered by generated-signature tests and Klix's signed example (see `docs/e2e.md`).
- `Gateway::setKlixClient()` was added beyond the original sketch so the transport can be
  injected in tests and by applications with their own HTTP stack.
