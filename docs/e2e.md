# End-to-end testing against the Klix sandbox

The unit suite never touches the network. These are the checks that need the
real gateway, plus the steps to repeat them.

## Automated smoke test

```bash
KLIX_BRAND_ID=... KLIX_API_KEY=... vendor/bin/phpunit --testsuite e2e
```

`tests/E2E/SandboxTest.php` creates a purchase and fetches it back, asserting the
redirect URL, amount and currency. It is skipped when the variables are absent.

Use the credentials Klix publishes at <https://developers.klix.app/test-environment/>:

- **full-flow** account — cards, holds, partial capture, release; test cards
  `4505 1312 3400 0029` (Visa, CVV 123, 06/28) and `5191 6312 3400 0024`
  (Mastercard, CVV 583, 06/28), 3-D Secure password `hint`.
- **simplified** account — payment method rendering and callbacks only.

Never call the live host or the live credentials from tests.

## Full browser flow (manual / Playwright)

1. Create a purchase with `returnUrl` / `failureUrl` pointing at any page you
   control (a placeholder such as `https://example.com/klix/ok` is enough to
   observe the redirect).
2. Open `checkout_url`, accept cookies, keep the "Karte" (card) tab active, and pay
   with one of the test cards above.
3. Klix shows "Maksājums veiksmīgs!" and offers to return to the merchant after a
   short countdown.
4. Verify the outcome with `fetchTransaction()` / `completePurchase()`.

The same page works for the authorization flow: create the purchase with
`'skipCapture' => true`, pay, and the purchase lands in `hold`. Then call
`capture()` (optionally with an amount) or `release()`.

## Webhook verification (manual procedure)

Automated tests generate real RSA-SHA256 signatures with a throwaway key
(`tests/SignatureFactory.php` + `tests/Mock/openssl.cnf`) and cover the documented
contract: `purchase.paid`, `payment.refunded`, invalid/missing signature, empty
body, duplicate deliveries, unknown events, missing `related_to`, and deliveries
before the customer returns. That proves the verification code, not Klix's
delivery path.

A live delivery has **not** been captured. To do it:

1. Expose a local endpoint with a tunnel (`cloudflared tunnel --url http://localhost:8080`,
   ngrok, or a staging host).
2. Create a purchase with `notifyUrl` set to the public endpoint and pay it with a
   test card. For webhooks, register the same URL in the merchant portal and
   subscribe to `purchase.paid`.
3. Store the raw body, the `X-Signature` header and all headers. Do not re-encode
   the body before verifying.
4. Run `$gateway->acceptNotification()` with the matching key:
   `GET /api/v1/public_key/` for `success_callback`, the webhook's own
   `publicKey` for webhook deliveries.
5. Sanitize the captured payload and add it plus the signature and public key to
   `tests/Mock/`; add a regression test.

Until that run is done, treat live delivery as unverified.

## What was verified on 2026-11-27

| Scenario | Result |
|---|---|
| Card purchase, 1.00 EUR | `created -> viewed -> paid`, `refund_availability: all` |
| Refund 0.50 without `client_name` | accepted; Payment `status: "success"`, purchase became `refunded` |
| Refund 0.10 with `client_name` | accepted; same Payment shape |
| Hold, 3.00 EUR (`skipCapture`) | `hold`, `refund_availability: none` |
| Partial capture 1.50 | `hold -> pending_capture -> paid`, `purchase.total` became 150 |
| Release, 2.00 EUR | `hold -> pending_release -> released` |
| Full-flow test brand `is_test` | `false` — do not use it to detect test traffic |

## Fixtures

The sanitized responses from these runs live in `tests/Mock/`:
`purchase-paid.json`, `purchase-hold.json`, `purchase-captured.json`,
`purchase-released.json`, `purchase-refunded.json`, `refund-payment.json`, and the
signed `callback-purchase-created.*` example. They contain placeholder ids,
merchant data, IPs and cardholder data; the signature fixtures are byte-exact and
protected from line-ending conversion by `.gitattributes`.

## Not covered yet

- A real webhook/`success_callback` delivery (procedure above).
- `pending_execute` purchases (slow bank/PIS payments), which need a bank sandbox.
