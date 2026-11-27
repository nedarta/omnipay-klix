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
`purchase-released.json`, `purchase-refunded.json`, `refund-payment.json`.
They contain placeholder ids, merchant data, IPs and cardholder data; the
signature fixtures are byte-exact and protected from line-ending conversion by
`.gitattributes`.

## Not covered yet

- A real webhook/`success_callback` delivery: Klix must reach a public URL, so this
  needs a tunnel (ngrok, Cloudflare Tunnel, or a deployed staging host). The
  signature path is covered by Klix's own signed example in `tests/Mock/`.
- `pending_execute` purchases (slow bank/PIS payments), which need a bank sandbox.
