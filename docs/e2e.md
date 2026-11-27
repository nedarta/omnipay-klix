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

## Webhook verification

Performed against the sandbox on 2026-11-27 with a temporary public endpoint
(cloudflared quick tunnel), one purchase paid by test card, a partial refund, and
both a `success_callback` and a webhook subscribed to `purchase.paid` +
`payment.refunded`:

- `purchase.paid` arrived twice: once as `success_callback`, once as a webhook,
  with byte-identical bodies.
- The callback verified with the company key from `GET /api/v1/public_key/`; the
  webhook verified with its own `public_key`. Cross-verification failed.
- `payment.refunded` arrived as a webhook only, with `status: success`,
  `payment_type: refund` and `related_to` pointing at the purchase.
- `acceptNotification()` matched both events against D-15, and
  `openssl dgst -sha256 -verify` independently agreed on both signatures.
- No retries or duplicates were observed while the endpoint answered 200.

The raw bodies are not committed: they embed the API caller's `created_from_ip` and
acquirer attempt metadata, and the signature forbids redaction. Payload shapes stay
covered by generated-signature tests.

To repeat it:

1. Expose a local endpoint with a tunnel (`cloudflared tunnel --url http://localhost:8080`,
   ngrok, or a staging host).
2. Create a purchase with `notifyUrl` set to the public endpoint and pay it with a
   test card. For webhooks, register the same URL and subscribe to `purchase.paid`
   and `payment.refunded`.
3. Store the raw body, the `X-Signature` header and all headers. Do not re-encode
   the body before verifying.
4. Run `$gateway->acceptNotification()` with the matching key:
   `GET /api/v1/public_key/` for `success_callback`, the webhook's own
   `publicKey` for webhook deliveries.
5. Do not commit the raw body unless you accept that it contains the caller IP;
   otherwise keep the generated-signature tests as the offline coverage.

## What was verified on 2026-11-27

| Scenario | Result |
|---|---|
| Card purchase, 1.00 EUR | `created -> viewed -> paid`, `refund_availability: all` |
| Refund 0.50 without `client_name` | accepted; Payment `status: "success"`, purchase became `refunded` |
| Refund 0.10 with `client_name` | accepted; same Payment shape |
| Hold, 3.00 EUR (`skipCapture`) | `hold`, `refund_availability: none` |
| Partial capture 1.50 | `hold -> pending_capture -> paid`, `purchase.total` became 150 |
| Release, 2.00 EUR | `hold -> pending_release -> released` |
| Signed `success_callback` | verified with the company key; `purchase.paid` |
| Signed webhook | verified with the webhook key; `purchase.paid`, later `payment.refunded` |
| Full-flow test brand `is_test` | `false` — do not use it to detect test traffic |

## Fixtures

The sanitized responses from these runs live in `tests/Mock/`:
`purchase-paid.json`, `purchase-hold.json`, `purchase-captured.json`,
`purchase-released.json`, `purchase-refunded.json`, `refund-payment.json`, and the
signed `callback-purchase-created.*` example. They contain placeholder ids,
merchant data, IPs and cardholder data; the signature fixtures are byte-exact and
protected from line-ending conversion by `.gitattributes`.

Klix's signed SDK example (`callback-purchase-created.*`) is the committed
real-signature regression test. The paid/refunded shapes use generated signatures:
their captured bodies could not be committed because they embed the API caller's
IP inside the signed bytes.

## Not covered yet

- `pending_execute` purchases (slow bank/PIS payments), which need a bank sandbox.
- A raw signed-delivery fixture: blocked by the caller IP embedded in the body.
