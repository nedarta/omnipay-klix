# AGENTS.md: `nedarta/omnipay-klix`

Living project document. Phase 1 / Phase 2 findings live in
[`docs/klix-notes.md`](docs/klix-notes.md) and
[`docs/decisions.md`](docs/decisions.md); this file records status and the rules
for continuing the work.

## Status

| Phase | State |
|---|---|
| 1. Research | done — `docs/klix-notes.md` |
| 2. Design decisions | done — `docs/decisions.md` (D-01 … D-15) |
| 3. Scaffold | done |
| 4. Implementation | done |
| 5. Testing | done: unit, sandbox E2E and real signed callbacks/webhooks |
| 6. Docs and release | docs/CHANGELOG done; tags v0.1.0–v0.2.1 released; Packagist live |

Repository: <https://github.com/nedarta/omnipay-klix> (public, `main`).
Packagist: <https://packagist.org/packages/nedarta/omnipay-klix>.

## Goal

An [Omnipay](https://omnipay.thephpleague.com/) v3 gateway, `nedarta/omnipay-klix`.
Transport goes through Omnipay's `$httpClient` (D-16); the official
`klix/klix-sdk-php` SDK is an optional adapter (`KlixSdkClient`).

v1 scope (owner-approved; a later review suggested deferring the last three to
v0.2, but they are implemented, unit-tested and verified on the sandbox, so they
stay):

- Redirect checkout (`purchase` → `checkout_url`)
- `completePurchase` / `fetchTransaction` status lookup
- `acceptNotification` with RSA signature verification
- `refund` (full and partial)
- `capture`, `release`, `void` (cancel) for `skipCapture` flows

Anything beyond this needs a decision first.

## Verified facts

These replace the initial guesses in the old brief:

- **PHP 8.0+**, not 7.2. `klix/klix-sdk-php` 4.0.0 (Guzzle + JsonMapper) and
  `omnipay/common` 3.5.1 both require it.
- One host for test and live: `https://portal.klix.app/api/v1/`. Credentials decide.
  `is_test` is **not** reliable (the full-flow test brand returns `false`).
- Auth: `Authorization: Bearer <secret key>`; `brand_id` travels in the body.
- Amounts are integers in minor units. `purchase.total` is computed by Klix.
  A partial capture rewrites it to the captured amount.
- `POST /purchases/` returns **201** and a `checkout_url`.
- Callbacks: `X-Signature` = base64 RSA PKCS#1 v1.5 over SHA-256 of the raw body.
  `success_callback` uses `GET /public_key/`; webhooks use their own `publicKey`.
- Refunds return a Payment whose `status` is `success` (undocumented). A partial
  refund still moves the purchase to `refunded`. `client_name` is optional.
  `isSuccessful()` means accepted; `isSettled()` means the money moved.
- There is no lookup by `reference`; persist the purchase id and use it on return.
- Item prices are major-unit decimals converted to integer minor units; totals are
  exact decimal arithmetic with half-up per line, and must equal `amount`.
- The SDK's models are lossy (`issued` is `int`, refund is typed as Purchase,
  newer fields absent). The gateway bypasses them and speaks arrays.
- Transport failures are sanitized: no Guzzle request, no Authorization header and
  no trace arguments are retained.
- Real signed deliveries were observed on 2026-11-27: `success_callback` signed by the
  company key, webhook signed by its own key, `purchase.paid` via both, and
  `payment.refunded` via the webhook. No raw body fixture is committed because the
  signed body contains the API caller's `created_from_ip`.

Full detail, including SDK defects D1–D10 and doc/SDK/observed discrepancies,
is in `docs/klix-notes.md`.

## Decisions in force

| # | Decision |
|---|---|
| D-01 | `KlixClientInterface` takes/returns arrays; `KlixSdkClient` reuses the SDK transport only |
| D-02 | Adapter throws `KlixApiException`; requests return `ErrorResponse`; caller errors throw `InvalidRequestException` |
| D-03 | Amounts pass through `getAmountInteger()`; item prices are converted to minor units; items must sum to `amount` |
| D-04 | `returnUrl` → `success_redirect` + `pending_redirect`; `cancelUrl` → `cancel_redirect`; `failureUrl` → `failure_redirect` (fallback `cancelUrl`, then `returnUrl`); `notifyUrl` → `success_callback` |
| D-05 | v1 API surface includes capture/release/void as distinct operations |
| D-06 | Notification requires a `publicKey` PEM; literal `\n` normalized; only `openssl_verify(...) === 1` passes |
| D-07 | `testMode` is a stored no-op; no `is_test` guard |
| D-08 | PHP `>=8.0`, omnipay/common `^3.5`, SDK `^4.0`, PHPUnit/PHPStan/CS-Fixer, CI 8.0–8.4 |
| D-09 | Standalone repo; fixtures committed; no credentials committed |
| D-10 | Refund accepts Payment (`status: success`) and `pending_refund` Purchase shapes |
| D-11 | `error` is `isFailed()`, not `isCancelled()`; `released`/`refunded`/`chargeback` map to none |
| D-12 | Errors sanitize transport exceptions; no Guzzle request, no trace arguments |
| D-13 | Item totals use exact decimal/integer arithmetic; quantities must be positive decimals |
| D-14 | `release()` has no `supports*` flag because Omnipay defines none |
| D-15 | Only `purchase.paid`/`purchase.captured` are `STATUS_COMPLETED`; refund/chargeback events are pending |
| D-16 | Transport is Omnipay's `$httpClient` (`HttpClient`); the SDK is an optional `KlixSdkClient` adapter |
| D-17 | `webhookPublicKey` is verified alongside `publicKey`, so one gateway handles callbacks and webhooks |
| D-18 | `isRefund()`/`isChargeback()`/`isChargebackReversed()` name reversal events; mapping is unchanged |
| D-19 | Line totals are integer-only (base-1000 split for fractional quantities), half-up |

## Tooling (MCP)

Preflight with `/mcp`; if a server is missing, use the fallback and say so.

| MCP | Use for | Fallback |
|---|---|---|
| `context7` | Omnipay v3, PHPUnit, Composer, Guzzle | `browse` official docs |
| `serena` | symbol-level reading of the SDK / omnipay-common / this repo | `grep`, direct reads |
| `browse` | Klix docs, reference gateways | search |
| `playwright` | driving the sandbox checkout | manual run per `docs/e2e.md` |
| `sequential-thinking` | design changes | reasoning recorded in `docs/decisions.md` |
| `rea` | wire-level verification against the sandbox | SDK source + sandbox responses |

`rea` / observation rules:

- Only our own sandbox brand and credentials; never another merchant's data or the
  live endpoint.
- Official documentation wins over anything observed. Mark undocumented behaviour
  **"observed, not documented"**; it can change without notice.
- Do not depend on an undocumented endpoint without checking Klix's terms and
  asking the owner.

## Commands

```bash
composer install
vendor/bin/phpunit --testsuite Klix        # unit suite, no network
vendor/bin/phpunit --testsuite e2e         # sandbox smoke test, needs env vars
vendor/bin/phpstan analyse
vendor/bin/php-cs-fixer fix --dry-run --diff
```

## Remaining work

1. **CI blocked externally.** GitHub Actions jobs fail to start with "account is
   locked due to a billing issue"; resolve in GitHub billing, then rerun the run
   for `main`. The workflow validates `composer.json`, resolves dependencies per
   PHP version (no lock file is committed) and includes a PHP 8.0
   `--prefer-lowest` job. It has not run on a runner.

   **The PHP 8.0 floor is verified locally, not in CI.** A clean `git archive`
   copy with `composer update --prefer-lowest --prefer-stable` on PHP 8.0.30
   (portable Windows NTS build) resolved PHPUnit 9.6.33, PHPStan 2.2.0,
   php-cs-fixer 3.0.0, omnipay/common 3.5.0 and symfony/http-foundation 5.4.57:
   97 tests / 373 assertions, PHPStan level 8 and CS-Fixer clean. Only
   `NotificationRequest` needed a typing fix, because Symfony 5.4's phpdoc types
   `Request::getContent()` as `string|resource`; runtime behaviour is unchanged.
   Docker is unavailable and the Ubuntu 26.04 WSL distro ships no php8.0
   packages, so this was not a container run.

   To repeat with Docker (`Dockerfile`, `php:8.0-cli`) or an Ubuntu 22.04/24.04
   WSL distro:

   ```bash
   sudo add-apt-repository ppa:ondrej/php && sudo apt update
   sudo apt install php8.0-cli php8.0-xml php8.0-mbstring php8.0-curl php8.0-zip unzip
   php8.0 -m | grep -i openssl   # OpenSSL ships inside php8.0-cli/php8.0-common
   ```

   There is no `php8.0-openssl` package on Debian or Ubuntu; `ext-openssl` is
   satisfied by the `openssl` module of the `php8.0-cli` / `php8.0-common`
   packages, so that check is the way to confirm it.
2. **Optional:** `pending_execute` coverage needs a slow bank/PIS sandbox; the
   `pendingRedirect` wiring is unit-tested only.
3. **Optional, after 0.2.x:** add `NotificationResponse::isReversal()` so callers
   need not string-match `payment.refunded` / `payment.charged_back` /
   `payment.chargeback_reversed`. The event-type branch remains the documented
   contract until then.

## Rules

- Never commit credentials or call the live Klix endpoint from tests or tooling.
- If docs and SDK disagree, trust the live API docs and log it in
  `docs/klix-notes.md`.
- Ask before hard-to-reverse decisions (public API, PHP support, undocumented
  endpoints).
- Keep commits small and focused.
- No Yii2-specific material.

## Definition of done

- [x] Unit tests pass, PHPStan level 8 clean, CS-Fixer clean.
- [x] Sandbox E2E flow passed: purchase, redirect, completion, refund, hold,
      partial capture, release.
- [x] Notification path exercised by a real webhook delivery (and a real
      `success_callback`); raw fixture intentionally not committed.
- [x] README matches actual behaviour.
- [x] `docs/klix-notes.md` and `docs/decisions.md` complete, observed behaviour
      marked as such.
