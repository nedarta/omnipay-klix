# Omnipay: Klix

[Omnipay](https://omnipay.thephpleague.com/) v3 gateway for **Klix** (by Citadele) hosted checkout.

Supports the redirect purchase flow, status lookup, refunds, capture/release of
authorized payments, cancellation, and signed webhook / callback verification.
It wraps the official [`klix/klix-sdk-php`](https://github.com/klix-app/merchant-api-php).

## Requirements

- PHP 8.0 or newer
- `ext-openssl` (webhook signature verification)
- An Omnipay v3 application

## Installation

```bash
composer require nedarta/omnipay-klix
```

## Gateway parameters

| Parameter | Required | Description |
|---|---|---|
| `brandId` | yes | Klix Brand ID |
| `apiKey` | yes | Klix secret key, sent as `Authorization: Bearer …` |
| `publicKey` | for notifications | PEM used to verify callback/webhook signatures |
| `testMode` | no | Stored for Omnipay convention. It does **not** change the endpoint: test vs live is decided by the credentials. |
| `endpoint` | no | Overrides the API base URL (default `https://portal.klix.app/api/v1/`) |

```php
use Omnipay\Omnipay;

$gateway = Omnipay::create('Klix');
$gateway->setBrandId(getenv('KLIX_BRAND_ID'));
$gateway->setApiKey(getenv('KLIX_API_KEY'));
$gateway->setPublicKey(file_get_contents('/path/to/klix-public-key.pem'));
```

## Purchase (redirect)

```php
$response = $gateway->purchase([
    'amount'       => '12.34',            // major units; converted to cents
    'currency'     => 'EUR',
    'description'  => 'Order #1001',
    'transactionId'=> 'ORDER-1001',       // becomes the Klix reference
    'clientEmail'  => 'buyer@example.com',// required by Klix
    'returnUrl'    => 'https://shop.test/klix/return',
    'cancelUrl'    => 'https://shop.test/cart',
    'notifyUrl'    => 'https://shop.test/klix/notify', // Klix success_callback
    'failureUrl'   => 'https://shop.test/klix/failure', // optional, defaults to returnUrl
    'language'     => 'lv',               // en, et, lt, lv
    // 'paymentMethod' => 'klix',         // restricts the checkout to one method
    // 'skipCapture'   => true,           // authorize only (hold), then capture/release
])->send();

if ($response->isRedirect()) {
    $response->redirect();                // or: header('Location: ' . $response->getRedirectUrl())
}

if (!$response->isSuccessful()) {
    // $response is an ErrorResponse here
    error_log($response->getMessage());
}
```

Items are optional. When you pass Omnipay items, each item becomes a Klix product
and `price` is converted from major to minor units:

```php
'items' => [
    ['name' => 'T-shirt', 'quantity' => 2, 'price' => '9.50'],
],
```

The Klix purchase id (used as `transactionReference`) is available via
`$response->getTransactionReference()`. Persist it and use it on return: Klix
does not add its own query parameters to your redirect URLs.

### Amounts

Klix stores every amount as an integer in the smallest indivisible currency unit
(cents for EUR). `amount` is passed through Omnipay's `getAmountInteger()`, so no
conversion happens for the total. Item prices are the exception: Omnipay keeps
them in major units, so they are multiplied by `10^decimals` and rounded.

## Complete the purchase

Klix redirects the customer back and (optionally) POSTs a signed callback.
Confirm the status before fulfilling an order:

```php
$response = $gateway->completePurchase([
    'transactionReference' => $purchaseId,
])->send();

if ($response->isSuccessful()) {
    // status === 'paid'
} elseif ($response->isPending()) {
    // created, hold, pending_execute, … — wait for the notification or poll again
} elseif ($response->isCancelled()) {
    // error, cancelled or expired
} else {
    // refunded, released, chargeback, …
}
```

`fetchTransaction()` performs the same lookup and returns the raw status through
`getStatus()`, `getAmountInteger()` and `getCurrency()`.

### Status mapping

| Klix status | Omnipay |
|---|---|
| `paid` | `isSuccessful()` |
| `created`, `sent`, `viewed`, `hold`, `preauthorized`, `overdue`, `pending_*` | `isPending()` |
| `cancelled`, `expired`, `error` | `isCancelled()` |
| `released`, `refunded`, `chargeback` | none of the above |

## Webhooks and success callbacks

Klix signs the **raw** request body with RSA PKCS#1 v1.5 / SHA-256 and sends the
base64 signature in `X-Signature`.

- `success_callback` payloads are signed with the company key from `GET /api/v1/public_key/`.
- Webhook payloads are signed with the per-webhook `publicKey` of that webhook.

Pass the matching PEM as `publicKey`; the gateway rejects missing or invalid
signatures with an exception.

```php
$notification = $gateway->acceptNotification(); // verifies immediately

switch ($notification->getTransactionStatus()) {
    case $notification::STATUS_COMPLETED: // paid, captured, refunded
    case $notification::STATUS_PENDING:   // created, hold, pending_execute, …
    case $notification::STATUS_FAILED:    // error, cancelled, expired
}

$notification->getTransactionReference();
$notification->getEventType();  // e.g. purchase.paid
```

Answer the callback with HTTP 200 once processed. Klix retries up to 8 times
over 36 hours and may deliver duplicates, so handling must be idempotent.

## Refund

```php
$response = $gateway->refund([
    'transactionReference' => $purchaseId,
    'amount'               => '5.00',        // omit for a full refund
    'clientName'           => 'Janis Kalnins', // optional; Klix does not require it
])->send();

$response->isSuccessful(); // accepted; the returned Payment reports status "success"
$response->isPending();    // Klix returned pending_refund; wait for payment.refunded
$response->getRefundId();
```

Klix only refunds paid purchases; check `refund_availability` / `refundable_amount`
on the fetched purchase when in doubt. Even a partial refund moves the purchase to
`status = refunded`, so a later `fetchTransaction()` no longer reports it as `paid`.

## Capture, release and void

```php
// Capture funds held after purchase(['skipCapture' => true])
$gateway->capture(['transactionReference' => $id, 'amount' => '10.00'])->send();

// Release a hold without taking the money
$gateway->release(['transactionReference' => $id])->send();

// Cancel a purchase that has not been paid
$gateway->void(['transactionReference' => $id])->send();
```

`void()` maps to Klix `cancel/`. It is not the same as `release()`: cancelling
prevents a payment, releasing frees an authorization hold.

## Errors

Invalid caller input (missing `amount`, `returnUrl`, `clientEmail`, …) throws
`Omnipay\Common\Exception\InvalidRequestException` before any HTTP call.

Anything Klix refuses is returned as an `Omnipay\Klix\Message\ErrorResponse`:

```php
$response->isSuccessful();   // false
$response->getMessage();     // first Klix message
$response->getCode();        // e.g. authentication_failed, min_length
$response->getStatusCode();  // HTTP status
$response->getFieldErrors(); // ['purchase.products' => [['message' => …, 'code' => …]]]
```

The API key is never included in error messages or exceptions.

## Testing against Klix

Klix publishes shared **test** credentials and test cards at
<https://developers.klix.app/test-environment/>. There is no separate test host: the
credentials decide. Do not rely on the `is_test` flag to detect test traffic — Klix's
own full-flow test brand returns `is_test: false` (observed).

The package's own sandbox smoke test is opt-in and reads `KLIX_BRAND_ID` /
`KLIX_API_KEY`:

```bash
vendor/bin/phpunit --testsuite e2e
```

It creates a purchase and fetches it back from the sandbox, and is skipped
without those environment variables. It never touches the live API. The full
browser flow that produced the fixtures is documented in [docs/e2e.md](docs/e2e.md).

## Yii2 example

```php
class KlixController extends \yii\web\Controller
{
    public $enableCsrfValidation = false;

    public function actionPay($orderId)
    {
        $order = Order::findOne($orderId);

        return $this->asJson(\Yii::$app->omnipay->purchase([
            'amount'        => $order->amount,
            'currency'      => 'EUR',
            'description'   => 'Order #' . $order->id,
            'transactionId' => (string) $order->id,
            'clientEmail'   => $order->email,
            'returnUrl'     => Url::to(['klix/return'], true),
            'notifyUrl'     => Url::to(['klix/notify'], true),
        ])->send()->getRedirectUrl());
    }

    public function actionReturn()
    {
        $notification = \Yii::$app->omnipay->completePurchase([
            'transactionReference' => \Yii::$app->request->get('klix_id'),
        ])->send();

        return $this->render('result', ['paid' => $notification->isSuccessful()]);
    }

    public function actionNotify()
    {
        $notification = \Yii::$app->omnipay->acceptNotification();

        if ($notification->getTransactionStatus() === $notification::STATUS_COMPLETED) {
            // mark the order as paid, idempotently
        }

        return 'OK';
    }
}
```

## Limitations

- `testMode` does not switch URLs (Klix uses one host).
- The customer email is required by Klix; provide `clientEmail` or a `card` with an email.
- `pending_redirect` / `pending_redirect_delay` are not exposed; a purchase stuck in
  `pending_execute` returns to `returnUrl` and reports `isPending()`.
- Kotlin/Java-style extras (billing templates, subscriptions, payouts) are out of scope.

## License

MIT. See [LICENSE](LICENSE).
