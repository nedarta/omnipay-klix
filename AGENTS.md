# AGENTS.md: `nedarta/omnipay-klix`

## Goal

Build an [Omnipay](https://omnipay.thephpleague.com/) v3 gateway package, `nedarta/omnipay-klix`, that wraps the official `klix/klix-sdk-php` SDK.

Supported in v1:

- Redirect checkout (create purchase, redirect to `checkout_url`)
- Payment status lookup after the customer returns
- Webhook (notification) handling with signature verification
- Refunds, if Klix supports them

Do not add anything beyond this without asking.

## Known facts

- `klix/klix-sdk-php` needs PHP 7.2+ with `curl`, `json` and `openssl`.
- Typical SDK flow: build `\Klix\Model\Purchase` (with `ClientDetails`, `PurchaseDetails`, `Product`, `brand_id`, `success_redirect`, `failure_redirect`), call `$klix->createPurchase($purchase)`, then redirect the user to `$result->checkout_url`.
- The client is constructed as `new \Klix\KlixApi($brand_id, $api_key, $endpoint)`. Verify the constructor in the installed version.
- Amounts: the SDK examples use `price = 100`. Confirm whether this is minor units (cents) or major units before writing any conversion code.

Treat everything above as a starting point and verify it against the installed SDK and the official Klix docs.

## Tools (MCP servers)

Preflight: run `/mcp` and confirm each server is connected. If one is failed or disabled, say so and use the fallback in the table instead of silently skipping it.

| MCP | Use for | Fallback |
|---|---|---|
| `context7` | Omnipay v3 docs, PHPUnit, Composer, Guzzle/PSR-18 | `browse` on official docs |
| `serena` | Symbol-level reading of `vendor/klix/klix-sdk-php`, `vendor/omnipay/common`, and navigating this repo | `grep` / reading files directly |
| `browse` | Official Klix API docs, READMEs of reference Omnipay gateways | `web_fetch` / search |
| `playwright` | Driving the Klix sandbox checkout page in the E2E test | Manual sandbox run, documented in `docs/e2e.md` |
| `sequential-thinking` | Design decisions in Phase 2 | Write the reasoning in `docs/decisions.md` |
| `rea` (reverse engineer anything) | Verifying real API behavior: SDK internals, requests the SDK actually sends, undocumented endpoints, webhook signing, capturing real response fixtures | Read SDK source with `serena` and use sandbox responses only |

`rea` rules:

- First list the tools it exposes, and use only what fits the task.
- Use it only against our own Klix sandbox brand and credentials. Never use it against other merchants' data or the live endpoint.
- Official documentation wins over anything observed. Record findings from `rea` as **"observed, not documented"**, because undocumented behavior can change without notice.
- Check Klix's API terms before depending on an undocumented endpoint. If it is not clearly allowed, leave it out of v1 or ask the user.

## Phase 1: Research (no production code)

Write findings to `docs/klix-notes.md`.

1. **SDK audit (serena):** list `KlixApi` methods and `Model\*` classes. Note which API features the SDK does **not** wrap (refunds, capture, release, cancel, webhook verification).
2. **API docs (browse):** record auth, live vs. sandbox endpoints, the purchase lifecycle and status values, how amounts and currency are expressed, and error formats. Cross-check against the SDK.
3. **Webhooks:** record exactly how signatures are produced and verified (algorithm, signed bytes, header name, where the public key comes from) and the event types.
4. **Reference gateways (browse, context7):** read one or two well-maintained redirect-based Omnipay gateways and copy their conventions (naming, parameters, response classes).
5. **Real behavior (rea):** capture sandbox request/response pairs for each purchase state and for failure cases. Save sanitized copies as fixtures in `tests/Mock/`.

Deliverable: `docs/klix-notes.md`, with every discrepancy between docs and SDK called out.

## Phase 2: Design decisions

Use `sequential-thinking` and record each outcome in `docs/decisions.md`:

- **SDK vs. Omnipay HTTP client.** The SDK uses curl internally, while Omnipay gateways normally use an injected PSR-18/Guzzle client. Default approach: put the SDK behind a thin adapter, `Client\KlixClientInterface`, so requests can be unit-tested without network calls.
- **Amounts and currency:** how to convert Omnipay's `getAmountInteger()` / decimal handling to what Klix expects.
- **Parameter mapping:** `returnUrl` → `success_redirect`, `cancelUrl` → `failure_redirect`, `transactionId` → purchase reference, customer details → `ClientDetails`, items → `Product`.
- **SDK gaps:** extend the adapter with direct HTTP calls, or leave the feature out of v1.
- **PHP and dependency constraints** compatible with both Omnipay v3 and the SDK.

## Phase 3: Scaffold

```
omnipay-klix/
├── composer.json        # nedarta/omnipay-klix, type library, PSR-4 Omnipay\Klix\
├── src/
│   ├── Gateway.php
│   ├── Client/          # adapter around the Klix SDK
│   └── Message/
├── tests/
│   └── Mock/            # sanitized JSON fixtures
├── docs/
├── README.md
├── CHANGELOG.md
└── LICENSE
```

- Require `omnipay/common` (^3), `klix/klix-sdk-php`, and a PHP constraint that fits both.
- Dev dependencies: PHPUnit, PHPStan or php-cs-fixer.
- Look up current stable versions with `context7`/`browse`; do not guess.

## Phase 4: Implementation

Work one feature at a time, tests first.

1. **`Gateway`**: name `Klix`; parameters `brandId`, `apiKey`, `testMode` (and the endpoint if needed); getters/setters; factory methods for each request.
2. **`PurchaseRequest` / `PurchaseResponse`**: create the purchase through the adapter. The response implements `RedirectResponseInterface` with `isRedirect()`, `getRedirectUrl()` and `getTransactionReference()`.
3. **`FetchTransactionRequest` / `CompletePurchaseRequest`**: fetch the purchase by ID after the customer returns, and map the Klix status to `isSuccessful()` / `isCancelled()` / `isPending()`.
4. **`RefundRequest`** (and capture/void only if Klix supports them).
5. **`NotificationRequest`**: implements `NotificationInterface`, verifies the signature, and returns the status. Reject missing or invalid signatures.
6. **Error handling**: one consistent failure-response path that surfaces Klix error messages and codes. Never leak API keys into exceptions or logs.

## Phase 5: Testing

- Unit tests for every request and response using a mocked adapter and the fixtures from Phase 1.
- Edge cases: invalid signature, unknown status, amount rounding, missing required parameters, API error responses.
- Static analysis and code style clean.
- **E2E (opt-in test group):** against the Klix sandbox, create a purchase, open `checkout_url` with `playwright`, complete the sandbox payment, then verify the completion and notification paths. Read credentials from environment variables only, and skip the group when they are absent.

## Phase 6: Docs and release

- README: installation, parameters, the purchase → redirect → complete flow, a webhook example, a refund example.
- Optional Yii2 controller example showing the redirect and notification endpoints.
- CHANGELOG, CI with a PHP version matrix, tag `v0.1.0`, submit to Packagist.

## Rules

- Never commit credentials, and never call the live Klix endpoint from tests or tooling.
- If docs and SDK disagree, trust the live API docs and log the discrepancy in `docs/klix-notes.md`.
- Ask the user before making a decision that is hard to reverse (public API of the package, supported PHP versions, relying on undocumented endpoints).
- Keep commits small and focused, one feature per commit.

## Definition of done

- All unit tests pass and static analysis is clean.
- The sandbox E2E flow passes at least once: purchase, redirect, completion, and notification.
- README matches the actual behavior of the code.
- `docs/klix-notes.md` and `docs/decisions.md` are complete, with items from `rea` marked "observed, not documented".
