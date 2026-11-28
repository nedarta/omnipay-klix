# Changelog

All notable changes to `nedarta/omnipay-klix` are documented here.

## 0.3.0 - 2026-11-28

### Added

- `webhookPublicKey`: verify webhook deliveries with the webhook's own key while
  `publicKey` keeps the company key used by `success_callback`. A delivery is
  accepted when either key verifies, so one gateway instance handles both.
- `isRefund()`, `isChargeback()` and `isChargebackReversed()` on the notification
  (and on `acceptNotification()`), so reversal events are identified without
  string-matching `getEventType()`. The `STATUS_PENDING` mapping is unchanged.

### Changed

- Transport now uses Omnipay's `$httpClient` (`Client\HttpClient`). A PSR-18 client
  or mock passed to `Omnipay::create()` is honoured; previously every call went
  through the Klix SDK and the injected client was ignored.
- `klix/klix-sdk-php` is no longer a runtime requirement: it moved to `suggest`
  (`require-dev` keeps the adapter tested). `KlixSdkClient` remains available for
  callers who want the SDK's Guzzle transport, and signature verification no longer
  calls the SDK.
- Line totals for fractional quantities are now computed with integer arithmetic
  only; the last `round()` on a double left the money path. Results are unchanged
  for ordinary amounts, and overflow still throws `InvalidRequestException`.

### Documented

- On Klix's shared public test brand, webhooks are brand-wide (observed, not
  documented): a handler can receive events for purchases it did not create. Ignore
  unknown references and keep notification handling idempotent.

### Fixed

- `NotificationRequest` reads the request body only if it is not a string, so the
  `string|resource` return that `symfony/http-foundation` 5.4 documents for
  `Request::getContent()` no longer fails PHPStan on the lowest dependency set.
  Normal string bodies behave exactly as before.

## 0.2.1 - 2026-11-27

### Added

- Minimal PHP 8.0 `Dockerfile` (git, unzip, Composer) plus `.dockerignore`, so the
  lowest-dependency suite can run without installing PHP or Composer on the host.

### Verified

- Captured real sandbox deliveries through a temporary public endpoint: `purchase.paid`
  as both `success_callback` (company key) and webhook (webhook key), and
  `payment.refunded` as a webhook (webhook key). Both signatures were confirmed with
  `acceptNotification()` and independently with `openssl dgst -sha256 -verify`.
  No raw fixture is committed because the signed body embeds the API caller's IP.

### Fixed

- `php-http/discovery` is explicitly disabled under `config.allow-plugins`, so
  `composer update`/`install` work non-interactively in Docker and CI instead of
  aborting on Composer's plugin prompt.
- Line totals no longer overflow on 32-bit PHP: whole quantities are multiplied in
  integers and only the sub-unit fraction uses double precision, so ordinary prices
  (e.g. 12.34 EUR) no longer throw "too large".

## 0.2.0 - 2026-11-27

### Added

- `AbstractResponse::getTransactionId()` returns Klix's `reference` (the merchant
  `transactionId`), so fetch/complete/notification responses can be cross-checked
  against the order.
- `FetchTransactionResponse::isAuthorized()` reports `hold`/`preauthorized`
  purchases (funds reserved, not captured) without changing `isSuccessful()` or
  `isPending()`.
- `RefundResponse::isSettled()` distinguishes a completed refund from an accepted
  one (`isSuccessful()` / `isPending()`).
- Reusable client contract test suite for `KlixClientInterface` implementations.
- Webhook contract tests with generated RSA signatures: paid/refunded payloads,
  duplicates, unknown events, missing `related_to`, invalid/missing signatures and
  malformed bodies.
- Tests for EUR/JPY/three-decimal currencies, fractional quantities, rounding
  boundaries and invalid amounts.

### Fixed

- Exceptions no longer retain the Guzzle request, so `getPrevious()` cannot expose
  the `Authorization` header. Traces are built with arguments suppressed so request
  payloads cannot leak either. Status, Klix code and field errors are preserved.
- Item totals are computed with exact decimal/integer arithmetic (half-up per line)
  instead of floats; zero, negative and non-numeric quantities are rejected.
- `pending` refunds are now treated as accepted-but-pending, consistently with
  `pending_refund`.

### Changed

- The default `KlixClient` (and its Guzzle client) is created once per request and
  reused instead of being rebuilt on every `getKlixClient()` call.
- **Behaviour change:** refund and chargeback notifications no longer report
  `STATUS_COMPLETED`/`STATUS_FAILED`. They return `STATUS_PENDING` and
  `isSuccessful()` is false, so a fulfilment handler can never act on a reversal;
  branch on `getEventType()` (`payment.refunded`, `payment.charged_back`,
  `payment.chargeback_reversed`). Only `purchase.paid` and `purchase.captured` are
  completed.
- Declared `ext-openssl` explicitly; notification signature verification calls
  `openssl_verify()`. `ext-json` is not declared because JSON is always bundled with
  PHP 8.0+.
- `composer.lock` is no longer committed and is ignored. CI resolves dependencies per
  PHP version and adds a PHP 8.0 `--prefer-lowest --prefer-stable` job, so the PHP 8.0
  claim is actually exercised instead of being blocked by a lock generated on PHP 8.4.
- `phpunit.xml.dist` no longer uses PHPUnit 10-only configuration, so the suite runs
  on PHPUnit 9.6 (PHP 8.0) and 11 alike.
- Documented the SDK transport trade-off: the package uses the SDK's Guzzle client,
  ignores Omnipay's `$this->httpClient`, and depends on `KlixApi` plus its protected
  `$client`. A compatibility test now guards both internals.

## 0.1.1 - 2026-11-27

### Changed

- `returnUrl` is also sent as `pending_redirect`, with optional `pendingUrl` and
  `pendingRedirectDelay`, so `pending_execute` purchases return to the merchant.
- `failureUrl` now falls back to `cancelUrl` before `returnUrl`.
- Itemised purchases are checked against `amount`; a mismatch throws
  `InvalidRequestException` instead of charging a different total.
- Klix `error` is reported by `isFailed()` instead of `isCancelled()`.
- Literal `\n` sequences in the configured `publicKey` are normalized before
  signature verification.

### Documented

- Persist the purchase id: Klix cannot look a purchase up by `reference`.
- Re-fetch the purchase before fulfilling an order; callbacks are snapshots.
- No `is_test` guard: the full-flow test brand returns `is_test: false`.

## 0.1.0 - 2026-11-27

### Added

- `Gateway` with `brandId`, `apiKey`, `publicKey`, `testMode` and `endpoint` parameters.
- `purchase()` — creates a Klix purchase and returns the hosted checkout redirect.
- `completePurchase()` and `fetchTransaction()` — look a purchase up and map its status.
- `refund()` — full and partial refunds, including the `pending_refund` outcome.
- `capture()` and `release()` — for purchases created with `skipCapture`.
- `void()` — cancels an unpaid purchase.
- `acceptNotification()` — verifies the `X-Signature` RSA signature over the raw body
  and exposes the event type and Omnipay notification status.
- Adapter-based client (`KlixClientInterface`) that keeps the SDK's transport but works
  with plain arrays, avoiding the SDK model gaps.
- Consistent `ErrorResponse` for API failures with Klix codes and field errors.
- Unit tests for payload mapping, status mapping, refunds, signature verification and the
  HTTP client, plus an opt-in sandbox test.

### Verified against the sandbox

- Card purchase, authorization hold, partial capture, release, partial refund and the
  `refunded` purchase state; fixtures captured from those runs.
- Callback signature verification against Klix's own signed example.

### Known limitations

- `testMode` does not change the endpoint; Klix decides test vs live by credentials.
- `pending_redirect` is not exposed.
- A live webhook delivery is not part of the automated suite (needs a public callback URL).
