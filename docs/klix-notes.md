# Klix integration notes (Phase 1 research)

Status: research complete, no production code written.
Date: 2026-11-27.

Versions audited:

| Package | Version | Notes |
|---|---|---|
| `klix/klix-sdk-php` | 4.0.0 (latest) | requires PHP >= 8.0, `guzzlehttp/guzzle` ^7.0, `netresearch/jsonmapper` ^4.0 |
| `omnipay/common` | 3.5.1 (latest) | requires PHP ^8, `moneyphp/money`, `symfony/http-foundation`, PSR-18 client |

Both dependencies force **PHP 8.0+**. The "PHP 7.2+" note in `AGENTS.md` matches older SDK releases (1.x/2.x), not 4.0.0.

## Sources

| Source | URL | Used for |
|---|---|---|
| Developer docs (rendered) | https://developers.klix.app/ | integration overview |
| Docs repo (markdown) | https://github.com/klix-app/klix-developer-documentation-website | `api.md`, `test-environment.md`, `payment-methods.md` |
| OpenAPI v1 document | https://portal.klix.app/api/schema/v1/ | schemas, statuses, events, error codes (single source of truth) |
| REST API reference | https://portal.klix.app/api | human-readable reference (same spec) |
| PHP SDK source | `vendor/klix/klix-sdk-php` (4.0.0) | API surface, serialization, signature helper |
| Reference gateway | `omnipay/mollie` (redirect flow) | Omnipay v3 conventions |
| Live sandbox | `https://portal.klix.app/api/v1/` with Klix's published test credentials | observed request/response pairs |

### Tooling preflight

`AGENTS.md` asks for serena and rea. At the start of the audit neither was connected, so the SDK
was read directly with `grep`/file reads (the documented fallback); serena became available
later but was not needed. `rea` is built for binaries/pages, whereas the SDK is plain PHP and
the sandbox was observed with a local recording endpoint plus real HTTP calls, so no `rea`
target was opened. Nothing in this document depends on `rea`.

## 1. SDK audit (`klix/klix-sdk-php` 4.0.0)

PSR-4 root `Klix\` -> `lib/`.

### 1.1 `Klix\KlixApi`

Constructor: `new KlixApi($brandId, $apiKey, $base = 'https://portal.klix.app/api/v1/', array $config = [])`.
It builds a Guzzle client with `base_uri = $base`; `$config` is passed straight to Guzzle.

| Method | HTTP | Endpoint | Returns |
|---|---|---|---|
| `getPaymentMethods($currency = 'EUR', $country = '', $language = '', $recurring = '', $skip_capture = '', $preauthorization = '')` | GET | `payment_methods/?brand_id=…&currency=…` | `Model\PaymentMethods` |
| `createPurchase(Purchase $purchase)` | POST | `purchases/` | `Model\Purchase` |
| `getPurchase($purchaseId)` | GET | `purchases/{id}/` | `Model\Purchase` |
| `cancelPurchase($purchaseId)` | POST | `purchases/{id}/cancel/` | `Model\Purchase` |
| `releasePurchase($purchaseId)` | POST | `purchases/{id}/release/` | `Model\Purchase` |
| `capturePurchase($purchaseId, $amount = null)` | POST | `purchases/{id}/capture/` | `Model\Purchase` |
| `chargePurchase($purchaseId, $token)` | POST | `purchases/{id}/charge/` | `Model\Purchase` |
| `deleteRecurringToken($purchaseId)` | POST | `purchases/{id}/delete_recurring_token/` | `Model\Purchase` |
| `refundPurchase($purchaseId, $amount = null, $client_name = null)` | POST | `purchases/{id}/refund/` | `Model\Purchase` (**see defect D1**) |
| `KlixApi::verify($content, $signature, $publicKey)` (static) | – | – | `bool` |

Everything v1 needs is wrapped, including refunds, capture and release. `getPaymentMethods` is the only list endpoint wrapped.

Not wrapped: clients, billing templates, invoices, subscriptions, webhook CRUD, `GET /public_key/`, balance/statements/payouts. None are needed for v1.

### 1.2 Models

`Model\Purchase` is both the create request body and the response object. Public properties (all untyped, serialized by a trait):

`id, client, purchase, payment, issuer_details, transaction_data, status, status_history, viewed_on, company_id, is_test, user_id, brand_id, billing_template_id, client_id, send_receipt, is_recurring_token, recurring_token, skip_capture, reference_generated, reference, issued, due, refund_availability, refundable_amount, currency_conversion, payment_method_whitelist, success_redirect, failure_redirect, cancel_redirect, success_callback, creator_agent, platform, product, created_from_ip, invoice_url, checkout_url, direct_post_url`

`Model\PurchaseDetails`: `currency, products, payment_method_details, total, language, notes, debt, subtotal_override, total_tax_override, total_discount_override, total_override, request_client_details, timezone, due_strict, email_message`.

`Model\Product`: `name, quantity, price, discount, tax_percent`.
`Model\ClientDetails`: `email, phone, full_name, personal_code, street_address, country, city, zip_code, shipping_*, cc, bcc, legal_name, brand_name, registration_number, tax_number`.
`Model\PaymentDetails`: `is_outgoing, payment_type, amount, currency, net_amount, fee_amount, pending_amount, pending_unfreeze_on, description, paid_on, remote_paid_on`.
`Model\PaymentMethods`, `Model\PaymentMethodDetails`, `Model\IssuerDetails`, `Model\BankAccount`, `Model\PisBulkPurchase` round out the set.

Serialization (`Model\JsonSerializer::jsonSerialize`) is `array_filter((array) $this, fn($p) => isset($p))`:

- `null` properties are dropped;
- **empty strings, `0`, and `false` are sent**;
- nested models serialize recursively because each implements `JsonSerializable`.

Consequence: any property the caller touches becomes part of the request. For example setting `$purchase->cancel_redirect = ''` sends `"cancel_redirect": ""`, which the API may reject as an invalid URL. The adapter must only set properties it means to send.

### 1.3 Wire format actually produced

Captured against a local recording endpoint (see `tests/Mock/` notes below). `POST /api/v1/purchases/` with a two-field product:

```json
{
    "client": {"email": "buyer@example.com", "phone": "+37120000000", "full_name": "Janis Kalnins"},
    "purchase": {
        "currency": "EUR",
        "products": [{"name": "Test item", "quantity": 1, "price": 1234, "tax_percent": 21}],
        "language": "lv"
    },
    "brand_id": "brand-123",
    "reference": "ORDER-1",
    "success_redirect": "https://shop.example.com/return?status=ok",
    "failure_redirect": "https://shop.example.com/return?status=fail",
    "cancel_redirect": "https://shop.example.com/cart",
    "success_callback": "https://shop.example.com/klix/notify"
}
```

Headers: `Authorization: Bearer <key>`, `Content-Type: application/json`, `User-Agent: GuzzleHttp/7`. **No `Accept` header is set.** The refund body is `{"amount": 500, "client_name": "Janis Kalnins"}`.

### 1.4 SDK gaps and defects

| # | Finding | Impact | Severity |
|---|---|---|---|
| D1 | `refundPurchase()` maps the response into `Model\Purchase`, but the API returns a **`Payment`** object (or a `Purchase` with `status = pending_refund`). | The refund id, `related_to`, and payment amounts are silently lost; `$result->status` is `null` on success. | high |
| D2 | `Purchase::$issued` is declared `int`, but the API returns an ISO date string (`"2026-11-27"`; OpenAPI `Timestamp` = `YYYY-MM-DD`). `JsonMapper` casts it, so `issued` arrives as `2026`. | Silent data corruption on every fetched purchase. | high |
| D3 | No HTTP error handling. Guzzle runs with default `http_errors = true`, so 400/401/404 throw `GuzzleHttp\Exception\ClientException`; the API's JSON error body is never parsed. | Callers cannot get Klix error codes/messages; exceptions carry the Guzzle request (which includes the `Authorization` header). | high |
| D4 | No timeout, retry or idempotency configuration; Guzzle defaults apply (`timeout = 0`, i.e. no timeout). | A hung Klix endpoint hangs the shop's request. | medium |
| D5 | Model property lists lag the API. Missing on `Purchase`: `pending_redirect`, `pending_redirect_delay`, `marked_as_paid`, `state`, `metadata`, `single_attempt`, `shipping_options`, `upsell_*`, `can_retrieve`, `tags`. Missing on `Product`: `category`, `total_price_override`. Missing on `PurchaseDetails`: `metadata`, `single_attempt`, `shipping_options`. Missing on `ClientDetails`: `state`, `shipping_state`, `delivery_methods`. | Cannot express newer API fields through the SDK at all (they are not declared, so they cannot be set). | medium |
| D6 | No helper to fetch the callback public key (`GET /public_key/`); only the static `verify()` takes a PEM the caller obtained by hand. | Notification verification needs its own key retrieval/config. | medium |
| D7 | `getPaymentMethods()` takes `$recurring`/`$skip_capture`/`$preauthorization` as strings and sends them verbatim (`'recurring=true'`), not booleans. | Easy to send a truthy-but-invalid value. | low |
| D8 | `request()` returns `json_decode($body)` and the result is fed to `JsonMapper`. A non-JSON body (HTML error page, empty 204) yields `null` and the mapper throws an unclear exception. | Poor diagnostics on gateway failures. | low |
| D9 | `KlixApi` has no interface; the Guzzle client is created inside the constructor and is not injectable as a PSR-18 client. | Cannot unit-test requests without network; forces the adapter approach. | medium |
| D10 | No `PATCH`/`DELETE` wrapper, no response status code exposure. | Not needed for v1. | low |

Verified working as documented: `createPurchase`, `getPurchase`, `getPaymentMethods`, `verify`.

## 2. HTTP API

### 2.1 Base URL, auth, environments

- Base: `https://portal.klix.app/api/v1/` (no separate sandbox host).
- Auth: `Authorization: Bearer <secret key>`; the **brand id** travels in the body (`brand_id`) or query string.
- Test vs live is decided by the credentials, not the URL. Test objects come back with `is_test: true`.
- Klix publishes two shared **test** brand/secret pairs for integration testing (one full-flow account with test cards, one "simplified" account that can only render checkout and fire webhooks). The secrets are deliberately not copied into this repo; see https://developers.klix.app/test-environment/.
- `POST /purchases/` answers **201 Created** (not 200).

### 2.2 Creating a purchase (fields relevant to v1)

From the OpenAPI `Purchase`/`PurchaseDetails`/`Product`/`ClientDetails` schemas:

| Field | Required | Notes |
|---|---|---|
| `brand_id` (uuid) | yes | |
| `client.email` | yes | other `client.*` fields optional |
| `purchase.products[]` | yes, min 1 | each needs `name` (<=256) and `price` |
| `purchase.products[].price` | yes | minor units, integer >= 0 |
| `purchase.products[].quantity` | no, default 1 | string-encoded float |
| `purchase.products[].discount` | no, default 0 | minor units |
| `purchase.products[].tax_percent` | no, default 0 | 0–100 |
| `purchase.currency` | no | ISO 4217, default `EUR` |
| `purchase.language` | no | `en`, `et`, `lt`, `lv`; default from brand (observed `lv`) |
| `purchase.notes` | no | <=10 000 |
| `purchase.total` | read-only | computed from products |
| `purchase.due_strict` | no, default false | |
| `due` | no | Unix timestamp; after it, purchase becomes `overdue` (or `expired` with `due_strict`) |
| `reference` | no, <=128 | becomes `reference` in the response; `reference_generated` if omitted |
| `success_redirect` / `failure_redirect` | no | where the customer is sent after payment |
| `cancel_redirect` | no | "Return to seller" button; does **not** cancel the purchase |
| `pending_redirect` / `pending_redirect_delay` | no | used when the purchase ends in `pending_execute` |
| `success_callback` | no | POST target for the signed purchase payload |
| `skip_capture` | no, default false | authorize only -> `hold`; needs capture/release |
| `force_recurring` | no | save card without asking |
| `payment_method_whitelist` | no | restrict methods, e.g. `["klix"]` |
| `checkout_url` | read-only | redirect the customer here; `?preferred=<method>` jumps straight to one method |

Defaults observed on the test brand (not documented): `purchase.language = "lv"`, `purchase.currency = "EUR"`, `due` = create time + ~1 hour, `timezone = "Europe/Riga"`, `platform = "api"`, `product = "purchases"`.

### 2.3 Status lifecycle

`Purchase.status` (OpenAPI enum, all 18 values):

```
created, sent, viewed, error, cancelled, overdue, expired,
hold, released, pending_release, pending_capture, preauthorized,
paid, pending_execute, pending_charge, chargeback,
pending_refund, refunded
```

Flow for a redirect purchase with `skip_capture = false`:

`created` -> (`viewed`) -> `paid` on success, or `error` / `cancelled` / `expired` on failure. Bank/PIS payments can stop at `pending_execute` first and later become `paid`, `hold` or `error`.

With `skip_capture = true`: `created` -> `hold` -> (`captured` = `paid`) or `released`. Refunds move `paid` -> `pending_refund` -> `refunded`, with the money movement represented by a separate `Payment` object. In practice a partial refund also moves the purchase to `refunded`, not just a full one.

Observed status histories on the sandbox (2026-11-27):

- card payment: `created -> viewed -> paid`
- partial capture: `created -> viewed -> hold -> pending_capture -> paid`
- release: `created -> viewed -> hold -> pending_release -> released`

The `pending_*` stages can pass within the same second, so a fetch immediately after the call usually sees the final status.

Mapping implemented by the gateway:

| Klix status | `isSuccessful()` | `isPending()` | `isCancelled()` | `isFailed()` |
|---|---|---|---|---|
| `paid` | true | false | false | false |
| `created`, `sent`, `viewed`, `hold`, `preauthorized`, `overdue` | false | true | false | false |
| `pending_execute`, `pending_charge`, `pending_capture`, `pending_release`, `pending_refund` | false | true | false | false |
| `cancelled`, `expired` | false | false | true | false |
| `error` | false | false | false | true |
| `released`, `refunded`, `chargeback` | false | false | false | false (needs `getStatus()` for details) |

`hold` is `pending` because the money is authorized but not captured; `overdue` is `pending` because it can still be paid. `error` is a failed attempt, not a cancellation — `isFailed()` is a gateway-specific accessor since Omnipay has no such interface method. The old draft mapped `error` to `isCancelled()` and listed `pending_release`/`overdue` twice; both were corrected.

### 2.3.1 Getting back to the purchase

`completePurchase()` needs the purchase id: the redirect URLs are fixed at creation time, before Klix returns the `id`, so nothing the customer brings back identifies the purchase. Store the id from the creation response (`getTransactionReference()`) against the order and use it on return.

Klix offers **no lookup by `reference`** (the OpenAPI document only exposes `GET /purchases/{id}/`), so the stored id is the only reliable handle. The checkout page itself gains `klix-id`/`klix-trid` query args while paying (observed), but those are not part of the documented redirect contract.

### 2.4 Amounts and currency

- Every monetary field is an **integer in minor units** ("1 cent for EUR, 1 Yen for JPY").
- `purchase.total` is computed by Klix from `products` (`price` x `quantity` - `discount`, plus tax), it is read-only.
- Currency is per purchase, ISO 4217, default EUR. There is no currency in the request URL for purchases (only `payment_methods` takes `?currency=`).
- A partial capture rewrites `purchase.total` down to the captured amount (observed: 3.00 held, 1.50 captured, `purchase.total` became 150) and releases the remainder.
- Omnipay's `getAmountInteger()` already returns minor units for the selected currency, so the conversion is a straight pass-through. Item `price` from Omnipay is in major units and must be multiplied by `10^decimals` with rounding, or `getAmountInteger()` should be used when no items are supplied.

### 2.5 Errors

Observed shapes (sanitized in `tests/Mock/error-*.json`):

| Case | Status | Body |
|---|---|---|
| unknown purchase | 404 | `{"detail": "Not found."}` |
| empty `purchase.products` | 400 | `{"purchase": {"products": [{"message": "Ensure this field has at least 1 elements.", "code": "min_length"}]}}` |
| wrong secret key | 401 | `{"__all__": [{"message": "Incorrect secret_key", "code": "authentication_failed"}]}` |

Structure: a map of **field path -> list of `{message, code}`**, plus a special `__all__` key for non-field errors. The OpenAPI example shows `__all__` as an object, the live API returns an **array** — trust the observed array (and accept both when parsing).

Operation failures that happen after validation use a flat code, e.g. `purchase_refund_error`, `purchase_capture_error`, `purchase_release_error`; details then live in `transaction_data.attempts[0].error` on the purchase.

`transaction_data.attempts[].error.code` carries ~90 payment decline codes (`insufficient_funds`, `expired_card`, `3ds_authentication_failed`, `user_cancelled`, `payment_expired`, ...). The full list is in the OpenAPI `Purchase` schema description.

### 2.6 Rate limits

`GET /payment_methods/` must be cached; Klix asks for at most one call per minute. No documented limit on purchase endpoints.

## 3. Webhooks and success callbacks

Klix has **two** asynchronous mechanisms:

1. `success_callback` on the purchase — a POST with the purchase payload, sent when a purchase is paid (or captured, or charged via a recurring token).
2. Webhooks registered in the merchant portal / Webhook API — POST with the object plus an `event_type` field, for any subscribed event.

Both use the same signing scheme but **different key pairs**:

| Mechanism | Key source |
|---|---|
| `success_callback` | `GET /api/v1/public_key/` (company-wide callback key) |
| Webhook | `Webhook.public_key` of that specific webhook |

### 3.1 Signature

- Header: `X-Signature`.
- Value: base64-encoded **RSA PKCS#1 v1.5** signature of the **SHA-256 digest of the raw request body**.
- SDK helper: `KlixApi::verify($content, $signature, $publicKey)` = `openssl_verify($content, base64_decode($signature), $publicKey, 'sha256WithRSAEncryption') === 1`. The strict `=== 1` matters: `openssl_verify()` also returns `-1` on error, which a loose truthy check would accept.
- Verify against the **exact raw body bytes**, before any JSON re-encoding. Whitespace or key-order changes invalidate it.
- The key from `GET /public_key/` is a JSON **string** whose embedded newlines are `\n` escapes; after `json_decode` it is a usable PEM. A key pasted with literal `\n` used to fail; the gateway now normalizes literal `\n` sequences in the configured `publicKey` before verifying (tested).

Verified in this session:

- the public example payload + signature + public key shipped in `vendor/klix/klix-sdk-php/examples/verify.php` verifies as `true`;
- appending one space, or dropping the last byte, verifies as `false`;
- a key with literal `\n` escapes verifies after normalization;
- an empty body and a missing `X-Signature` are rejected before any crypto runs.

So the SDK example is a genuine signed payload (event `purchase.created`), and it is kept as a fixture (`tests/Mock/callback-purchase-created.*`).

### 3.2 Delivery

- The endpoint must answer with a 2xx; anything else is retried. Up to 8 extra attempts with exponential backoff, giving up 36 hours after the trigger.
- Deliveries are sequential per source object (no `purchase.paid` before its `purchase.created`).
- Duplicates are possible after network faults, so notification handling must be idempotent.
- Payload is a snapshot of the object at event time, not a live view. Fetch the purchase again before fulfilling an order if the decision is financially significant (Klix's own docs say to treat a purchase as paid only after checking status).

### 3.3 Events

29 event types; the ones that matter for v1:

`purchase.created`, `purchase.paid`, `purchase.payment_failure`, `purchase.cancelled`, `purchase.hold`, `purchase.captured`, `purchase.released`, `purchase.preauthorized`, `purchase.pending_execute`, `purchase.pending_capture`, `purchase.pending_release`, `purchase.pending_refund`, `payment.refunded`, `payment.charged_back`, `payment.chargeback_reversed`, plus payout/billing/subscription events.

`payment.refunded` delivers a **Payment**, not a Purchase — it has `related_to: {type: "purchase", id: ...}`.

### 3.4 Verified delivery (2026-11-27, observed, not documented)

A real sandbox purchase was paid and refunded with a temporary public capture endpoint
(now removed), with both a `success_callback` and a webhook registered for
`purchase.paid` + `payment.refunded`:

| Observation | Result |
|---|---|
| `success_callback` for the payment | arrived ~25 s after payment, `event_type = purchase.paid`, `status = paid` |
| Webhook for the payment | arrived ~25 s after the callback, same event and body |
| Callback vs webhook body | byte-identical (SHA-256 `cae7d296…`); only the signature differs |
| Callback signature | verifies with the company key from `GET /public_key/`, fails with the webhook key |
| Webhook signature | verifies with the webhook's own `public_key`, fails with the company key |
| `X-Signature` | 512 base64 characters (3072-bit RSA); `openssl dgst -sha256 -verify` agrees with the package |
| Headers | `Content-Type: application/json`, `User-Agent: Webhooks/v1` for **both** mechanisms, `X-Signature` |
| Refund | no `success_callback`; one webhook arrived ~90 s after the refund |
| Refund event | `event_type = payment.refunded`, `status = success`, `payment_type = refund`, `related_to` = purchase id (SHA-256 `7acc514d…`) |
| Retries/duplicates | none observed for our events while the endpoint answered 200 |

Additional findings:

- The shared test brand is used by other testers: the webhook also delivered an unrelated
  `purchase.paid` for a different purchase. Test webhooks are brand-wide.
- `is_test` was `false` on the full-flow test brand again.
- Raw bodies contain the API caller's `created_from_ip` and acquirer attempt metadata. Because
  the body is signed, it cannot be sanitized without breaking the signature, so **no raw
  callback fixture is committed**. The paid/refunded shapes remain covered by tests that
  generate real RSA signatures.
- The delivery body must be verified byte-for-byte; Klix retries for up to 36 hours and can
  deliver duplicates.

## 4. Refunds

- `POST /api/v1/purchases/{id}/refund/`, body `{"amount": <minor units>, "client_name": "<max 70 chars>"}`.
- `amount` is optional; without it the whole `refundable_amount` is refunded.
- **`client_name` is not required.** The OpenAPI request schema lists it as required, but
  refunds both with and without it succeeded on the sandbox (observed 2026-11-27). Send it
  when the caller provides one; otherwise omit it.
- Success (`200`) normally returns a **Payment** object. If the acquirer is slow it returns a
  **Purchase** with `status = pending_refund`, and the final `payment.refunded` webhook follows.
- The Payment returned on success carries an **undocumented `status: "success"`** field (it is
  not in the OpenAPI Payment schema). `is_outgoing` is `true` and `payment_type` is `refund`.
  The package treats `success`/`succeeded`/`paid` as settled, `pending`/`pending_refund` as
  accepted-but-not-settled, and everything else as unsuccessful.
- A partial refund still moves the purchase itself to `status = refunded` while
  `refundable_amount` keeps the remainder. The purchase is therefore no longer `paid` for
  status-mapping purposes.
- Failure returns `400` with code `purchase_refund_error` (or
  `purchase_refund_invalid_amount` for a non-positive amount); details in
  `transaction_data.attempts[0].error`.
- `Purchase.refund_availability` decides what is allowed: `all`, `full_only`,
  `partial_only`, `pis_all`, `pis_partial`, `none`. `refundable_amount` is the ceiling.
- Before payment `refund_availability = "none"` (observed).

Consequence for the package: an Omnipay `refund()` is genuinely available, but its response cannot be modelled as a Purchase. It needs its own response class reading the `Payment` body, with a fallback for the `pending_refund` Purchase body.

## 5. Omnipay v3 conventions (from `omnipay/mollie`)

- `Gateway extends AbstractGateway`; `getName()` returns the display name; `getDefaultParameters()` lists gateway parameters; one factory method per operation (`purchase()`, `completePurchase()`, `fetchTransaction()`, `refund()`, `acceptNotification()`), each delegating to `createRequest(Class, $parameters)`.
- Request classes extend `Omnipay\Common\Message\AbstractRequest`, implement `getData()` (validate + build the payload) and `sendData($data)` (call the API, wrap the payload in a response object). `send()` calls both.
- Response classes extend `AbstractResponse`; the raw decoded body is available as `$this->data`. `PurchaseResponse::isSuccessful()` returns **false** for redirect-based gateways; `CompletePurchaseResponse` is successful only when the provider says paid.
- `NotificationInterface` provides `STATUS_COMPLETED`, `STATUS_PENDING`, `STATUS_FAILED` plus `getTransactionReference()`, `getTransactionStatus()`, `getMessage()`.
- `Gateway` exposes `supportsPurchase()`, `supportsCompletePurchase()`, `supportsFetchTransaction()`, `supportsRefund()`, `supportsAcceptNotification()`, `supportsCapture()`, `supportsVoid()` — these should reflect what the package actually implements.

## 6. Fixtures produced

`tests/Mock/`:

| File | Origin | Content |
|---|---|---|
| `purchase-created.json` | observed on the sandbox, sanitized | full 201 body for a 1 EUR purchase |
| `purchase-paid.json` | observed, sanitized | paid card purchase (`refund_availability: all`) |
| `purchase-refunded.json` | observed, sanitized | purchase after a partial refund: `status = refunded`, `refundable_amount` reduced |
| `purchase-hold.json` | observed, sanitized | `skip_capture` purchase after authorization: `status = hold` |
| `purchase-captured.json` | observed, sanitized | partially captured purchase: `status = paid`, `purchase.total` reduced to the captured amount |
| `purchase-released.json` | observed, sanitized | released authorization: `status = released` |
| `refund-payment.json` | observed, sanitized | refund Payment with the undocumented `status: "success"` |
| `error-validation-400.json` | observed, sanitized | status + field-map error body |
| `error-unauthorized-401.json` | observed, sanitized | `__all__` array error body |
| `error-not-found-404.json` | observed, sanitized | `{"detail": "Not found."}` |
| `callback-purchase-created.json` | Klix's own SDK example | raw signed callback body |
| `callback-purchase-created.sig` | same | base64 `X-Signature` value |
| `callback-public-key.pem` | same | PEM that verifies the pair |

Sanitization: real purchase/client/company ids, the merchant identity, cardholder data,
acquirer payloads, attempt IPs and reference were replaced. `is_test` is kept as observed
(`false` on the full-flow test brand, see §7), and `issued` keeps the `"2026-11-27"` string so
defect D2 is reproducible in tests.

Still not captured: a real webhook delivery with its `X-Signature` (needs a publicly reachable
callback URL). The signature scheme itself is verified against Klix's published example.

## 7. Discrepancies (docs vs SDK vs observed)

| # | Docs say | Reality | Action |
|---|---|---|---|
| 1 | SDK needs PHP 7.2+ | SDK 4.0.0 and omnipay/common 3.5.1 both need PHP 8.0+ | require `^8.0` |
| 2 | `Purchase.issued` is a `Timestamp` (`YYYY-MM-DD`) | SDK declares `int`, JsonMapper truncates `"2026-11-27"` to `2026` | bypass/correct in the adapter; test it |
| 3 | refund returns a Payment | SDK types it as `Purchase` | custom refund response |
| 4 | `__all__` example is an object | observed as an array of `{message, code}` | accept both |
| 5 | `client_name` required on refund | description says optional with fallback | test on sandbox; send `clientName` when available |
| 6 | `payment_methods` rate limited to 1/min | not enforced client-side by the SDK | document, don't call in a loop |
| 7 | `AGENTS.md`: redirect only, "refunds if supported" | refunds, capture, release, cancel are all supported and wrapped | scope question for the user |
| 8 | Payment schema has no status field | refund Payments return `status: "success"` | handle it in `RefundResponse` |
| 9 | refund `client_name` "required" in the request schema | omitted and the partial refund succeeded | send it only when the caller has one |
| 10 | refunding is a Payment-level action | a **partial** refund still sets the purchase `status` to `refunded` | document; `isSuccessful()` is false afterwards |
| 11 | `is_test` identifies test traffic | the full-flow test brand returned `is_test: false` | never rely on `is_test` to pick an environment |
| 12 | partial capture amount is optional | it rewrites `purchase.total` to the captured amount | report the captured total, not the original |
| 13 | `pending_capture` / `pending_release` imply a wait | both completed within the same second | treat them as pending but poll/fetch immediately |
| 14 | `AGENTS.md`: PHP 7.2+ | both dependencies need PHP 8.0+ | `composer.json` requires `>=8.0`; AGENTS.md corrected |
| 15 | `AGENTS.md`: `cancelUrl` → `failure_redirect` | Klix has separate `cancel_redirect` and `failure_redirect` | `cancelUrl` → `cancel_redirect`; `failureUrl` (fallback `cancelUrl`, then `returnUrl`) → `failure_redirect` |
| 16 | `reference` looks usable as an order handle | the API only exposes `GET /purchases/{id}/`; no lookup by reference | persist and return the purchase id |
| 17 | a `pending_execute` purchase shows Klix's waiting screen | `pending_redirect` sends the customer back with the pending status | `returnUrl` is also sent as `pending_redirect` |
| 18 | `testMode` can guard against live charges | `is_test` was `false` on Klix's own full-flow test brand | no `is_test` guard; testMode stays a no-op |
| 19 | an itemised order and `amount` may disagree | Klix would silently charge the products total | the package reconciles them and throws |

## 8. Resolved and remaining questions

Resolved during implementation:

1. **Public API surface.** The owner chose purchase/complete/fetch/notification/refund plus
   capture, void (cancel) and a separate release. A later review recommended deferring
   capture/release/void to v0.2; the owner's decision stands and those paths are implemented,
   tested and verified against the sandbox.
2. **Adapter boundary.** `KlixClientInterface` speaks arrays; the SDK supplies transport only.
   A PSR-18 adapter could replace it later without touching the Omnipay layer.
3. **Signing key.** Required `publicKey` parameter, with literal `\n` normalization.
4. **`testMode`.** Stored no-op; an `is_test` guard was rejected because the flag is unreliable.
5. **`client_name`.** Optional; both variants verified on the sandbox.

Still open:

- A live webhook delivery with a real `X-Signature` header has not been captured; it needs a
  publicly reachable callback URL. The verification code is tested against Klix's own signed
  example and a tampered body instead.
- `pending_execute` itself was not reproduced (needs a slow bank/PIS sandbox), so
  `pending_redirect` is wired but only covered by unit tests.
