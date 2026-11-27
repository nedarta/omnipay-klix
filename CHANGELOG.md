# Changelog

All notable changes to `nedarta/omnipay-klix` are documented here.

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
