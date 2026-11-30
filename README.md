# Bachs Laravel

A fluent, native Laravel integration for the [Bachs.io](https://bachs.io) payment API.

This package provides a clean Facade for interacting with the Bachs API — Checkout Sessions, Products, Customers, the Customer Portal, and Subscriptions — and automatically handles secure webhook signature verification out of the box.

## Requirements

- PHP 8.2 or higher
- Laravel 10, 11, 12 or 13

Upgrading from v1? Read [Upgrading from v1 to v2](#upgrading-from-v1-to-v2) first.

## Installation

You can install the package via composer:

```bash
composer require kodedjackson/bachs-laravel
```

Publish the configuration file:

```bash
php artisan vendor:publish --tag="bachs-config"
```

This will create a `config/bachs.php` file in your application where you can configure your default settings.

## Configuration

Add your Bachs API keys to your `.env` file. You can find these in your Bachs developer dashboard.

```env
BACHS_PUBLIC_KEY=pk_test_...
BACHS_SECRET_KEY=sk_sandbox_...
BACHS_WEBHOOK_SECRET=whsec_...
BACHS_BASE_URL=https://sandbox-api.bachs.io/v1
BACHS_CURRENCY=USD
BACHS_WEBHOOK_TOLERANCE=300

# Optional
BACHS_SUCCESS_URL=https://yourdomain.com/thanks
BACHS_CANCEL_URL=https://yourdomain.com/cart
BACHS_TIMEOUT=30
BACHS_MAX_RETRIES=2
BACHS_WEBHOOK_DEDUPE=true
BACHS_WEBHOOK_DEDUPE_TTL=86400
```

> **Important:** If `BACHS_BASE_URL` isn't set, the package uses the **live** API (`https://api.bachs.io/v1`). Set it to the sandbox URL above in every non-production environment. When moving to production, change it to the live URL and use your live keys.

| Variable | Default | Meaning |
|---|---|---|
| `BACHS_BASE_URL` | `https://api.bachs.io/v1` (live) | API host that requests are sent to. |
| `BACHS_CURRENCY` | `USD` | Used by `createProduct()` when the `price` doesn't set a `currency`. |
| `BACHS_WEBHOOK_TOLERANCE` | `300` | Seconds a webhook delivery's timestamp may drift before it's rejected as stale. |
| `BACHS_SUCCESS_URL` / `BACHS_CANCEL_URL` | none | Used by `createCheckoutSession()` when the payload doesn't set `success_url` / `cancel_url`. |
| `BACHS_TIMEOUT` | `30` | Seconds allowed per API request. |
| `BACHS_MAX_RETRIES` | `2` | Extra attempts for reads (GET) after a network error or a 429/500/502/503/504. Writes are never retried automatically. |
| `BACHS_WEBHOOK_DEDUPE` | `true` | Skip webhook events whose `id` was already handled. |
| `BACHS_WEBHOOK_DEDUPE_TTL` | `86400` | Seconds a handled event id is remembered. |
| `BACHS_WEBHOOK_DEDUPE_STORE` | default store | Cache store used for deduplication. |

## Usage

### 1. Creating a Checkout Session

You can create a hosted checkout session by passing a `pricing` array for raw amounts, or a `product_cart` array for catalog items.

```php
use Kodedjackson\Bachs\Facades\Bachs;

$session = Bachs::createCheckoutSession([
    'pricing' => [
        'currency' => 'USD',
        'amount' => '42.00',
    ],
    'customer' => [
        'email' => 'jane@example.com',
        'name' => 'Jane Doe',
    ],
    'success_url' => url('/thanks'), // Must be a public URL in Live mode
    'cancel_url' => url('/cart'),
]);

// Redirect the user to the Bachs hosted checkout page
return redirect($session['checkout_url']);
```

### 2. Creating a Product

You can create a product in your Bachs catalog. If you omit the currency, the package will automatically use your configured default (`BACHS_CURRENCY`).

```php
use Kodedjackson\Bachs\Facades\Bachs;

$product = Bachs::createProduct([
    'name' => 'Pro Plan',
    'description' => 'Monthly access to all Pro features.',
    'price' => [
        'price_type' => 'fixed',
        'amount' => '29.00',
    ],
    'billing_cycle' => [
        'interval' => 'month',
        'frequency' => 1,
    ],
]);
```

Add a `billing_cycle` and the product becomes recurring — checking out for it starts a **subscription** (see below). Leave it off for a one-time product.

### 3. Managing products

```php
$product = Bachs::getProduct('prod_abc123');

// Send only the fields you want to change
Bachs::updateProduct('prod_abc123', ['description' => 'Now with priority support.']);

// One page, or every product (archived products are excluded unless you ask)
$page = Bachs::listProducts(['limit' => 20]);
$all = Bachs::allProducts(['include_archived' => true]);

// Stop selling a product in new checkouts (existing subscriptions keep billing)
Bachs::archiveProduct('prod_abc123');
Bachs::unarchiveProduct('prod_abc123');
```

### 4. Retrieving a checkout session

Look a checkout up by its id, for example to show its status on your success page. Fulfil orders from the [webhooks](#handling-webhooks), not from this call.

```php
$checkout = Bachs::getCheckoutSession('chk_1a2b3c4d5e6f');
```

## Customers

A customer groups a buyer's payments, subscriptions and saved payment methods under one record. Bachs creates one automatically the first time someone pays (matched by email). Creating them yourself lets you attach your own ids, pre-fill checkout, and reconcile against your system.

```php
// Create. Only 'email' is required.
$customer = Bachs::withIdempotencyKey("customer-user-{$user->id}")->createCustomer([
    'email' => $user->email,
    'name' => $user->name,
    'metadata' => ['user_id' => (string) $user->id],
]);

$user->update(['bachs_customer_id' => $customer['customer_id']]);

// Retrieve, update
$customer = Bachs::getCustomer('cust_1a2b3c4d5e6f');
Bachs::updateCustomer('cust_1a2b3c4d5e6f', ['name' => 'Jane A. Doe']);

// Search one page, walk all of them, or find one by exact email
$page = Bachs::listCustomers(['search' => 'jane@example.com']);
$all = Bachs::allCustomers();
$customer = Bachs::findCustomerByEmail('jane@example.com'); // array or null
```

`updateCustomer()` only changes the fields you send, with one exception: `billing_address` is replaced as a whole. Any part of the address you leave out becomes `null`, and sending `null` clears it.

Pass the customer to a checkout so the payment is tied to that record:

```php
Bachs::createCheckoutSession([
    'product_cart' => [['product_id' => 'prod_abc123', 'quantity' => 1]],
    'customer' => ['customer_id' => $user->bachs_customer_id],
]);
```

### Customer portal

The customer portal is a page hosted by Bachs where customers manage their own subscriptions, invoices, cards and contact details. Create a fresh session every time a customer asks for it, and redirect them straight to it:

```php
use Illuminate\Http\Request;
use Kodedjackson\Bachs\Facades\Bachs;

Route::get('/billing', function (Request $request) {
    return redirect()->away(Bachs::customerPortalUrl($request->user()->bachs_customer_id));
})->middleware('auth');
```

Portal URLs are short-lived and work as a login, so never log, store or email them. `createCustomerPortalSession()` returns the full `['id' => 'psn_...', 'url' => ...]` response if you want the session id for your own logs.

## Pagination

List endpoints return one page at a time (`items` and `pagination`). There are two ways to read them:

- `listCustomers()`, `listProducts()` and `listSubscriptions()` return a single page. Pass `limit` (up to 100) and the `cursor` from the previous page's `pagination.next_cursor`.
- `allCustomers()`, `allProducts()` and `allSubscriptions()` return a lazy collection of every matching item. It requests pages of 100, and only fetches the next page when you reach it, so `->first()` or `->take(10)` never fetches more than it needs.

```php
Bachs::allCustomers()
    ->filter(fn ($customer) => ($customer['metadata']['plan'] ?? null) === 'pro')
    ->each(fn ($customer) => /* ... */ null);
```

For any other list endpoint, use `Bachs::paginate('/path', $query)`.

## Subscriptions

A subscription is a customer's ongoing, recurring relationship with a product. There's no "create subscription" call — a subscription is created automatically the moment a customer completes a checkout for a product that has a `billing_cycle`. From there, Bachs renews it automatically: at the end of each period it opens an invoice and charges the customer's saved card off-session.

### Selling a subscription

Give a product a `billing_cycle` (and, optionally, a `trial_period` — see [Trials](#trials)) and sell it exactly like any other product cart item:

```php
use Kodedjackson\Bachs\Facades\Bachs;

$session = Bachs::createCheckoutSession([
    'product_cart' => [
        ['product_id' => 'prod_abc123', 'quantity' => 1],
    ],
    'customer' => [
        'email' => 'jane@example.com',
    ],
    'success_url' => url('/thanks'),
    'cancel_url' => url('/pricing'),
]);

return redirect($session['checkout_url']);
```

If `prod_abc123` has a `billing_cycle`, completing that checkout creates the subscription and bills the first cycle. The saved card is reused for every renewal.

### Subscription statuses

| Status | Meaning |
|---|---|
| `trialing` | In a free trial. No charge yet — the first charge happens when the trial ends. |
| `active` | Billing normally. The card is charged at the end of each cycle. |
| `past_due` | A renewal charge failed and Bachs is retrying (see [Failed payments](#failed-payments--payment-recovery)). |
| `unpaid` | Recovery was exhausted and the account is set to keep unpaid subscriptions. A later successful payment reactivates it. |
| `canceled` | Terminal. No further charges; a later payment can't revive it. |

### Retrieving subscriptions

```php
// One page (filter with 'customer_id', 'status', 'limit', 'cursor')
$page = Bachs::listSubscriptions(['status' => 'active']);

// Every matching subscription, fetched page by page as you iterate
foreach (Bachs::allSubscriptions(['status' => 'past_due']) as $subscription) {
    // ...
}

// Get a single subscription
$subscription = Bachs::getSubscription('sub_1a2b3c4d5e6f');
```

See [Pagination](#pagination) for how the `all*()` methods work.

### Managing subscriptions

Every change to a subscription carries exactly one intent — change the plan, change the seat count, move the trial, swap the payment method, or update metadata. The Bachs API rejects a request that combines them, so the client exposes one focused method per intent, all built on `updateSubscription()`:

```php
// Change the plan. proration_behavior: 'invoice_now' (default), 'next_cycle', or 'none'.
Bachs::changeSubscriptionPlan('sub_1a2b3c4d5e6f', 'prod_premium', 'invoice_now');

// Swap the saved payment method
Bachs::updateSubscriptionPaymentMethod('sub_1a2b3c4d5e6f', 'pm_9f8e7d6c5b');

// Merge metadata (send a key with an empty string to remove it)
Bachs::updateSubscriptionMetadata('sub_1a2b3c4d5e6f', ['plan_tier' => 'pro']);

// Set the seat count on a per-seat plan (the new total, not the number to add)
Bachs::updateSubscriptionSeats('sub_1a2b3c4d5e6f', 5, 'invoice_now');

// Or drop down to the raw call for anything else
Bachs::updateSubscription('sub_1a2b3c4d5e6f', ['product_id' => 'prod_premium']);
```

The target product must have a price in the subscription's currency, or the request fails. Moving to a product with a different billing cycle (for example monthly to annual) isn't applied right away: Bachs stages it in the subscription's `pending_update` and applies it at the next renewal.

### Seats

For per-seat pricing, the plan's price is the price of one seat. `updateSubscriptionSeats()` sets the new **total**: to go from 3 seats to 5, pass `5`.

- **Adding seats** charges the difference for the rest of the current period, according to `proration_behavior`: `invoice_now` (default) charges now, `next_cycle` adds it to the next renewal, `none` charges nothing.
- **Removing seats** always becomes prorated credit, whatever `proration_behavior` you pass.

A subscription with more than one priced item needs the item to change, passed as the fourth argument: `updateSubscriptionSeats($id, 5, 'invoice_now', 'si_...')`. The subscription must be `active`, `trialing` or `past_due`, and `$seats` must be at least 1. A lower value throws PHP's `InvalidArgumentException` without sending a request.

### Canceling subscriptions

```php
// Let it run out the period the customer already paid for
Bachs::cancelSubscriptionAtPeriodEnd('sub_1a2b3c4d5e6f', 'Customer requested');

// Cancel right now
Bachs::cancelSubscriptionImmediately('sub_1a2b3c4d5e6f');

// Or send the cancellation payload yourself
Bachs::cancelSubscription('sub_1a2b3c4d5e6f', ['cancel_at_period_end' => true]);
```

> **Warning:** `cancelSubscription()` cancels **immediately** unless you pass `'cancel_at_period_end' => true`.

`reason` is optional (max 255 characters) and stored on the subscription. `cancel_at_period_end` sets `cancel_at_period_end: true` and the subscription keeps working until `current_period_end`; canceling immediately ends access straight away. Once `canceled`, a subscription is terminal — the customer has to start a new one.

## Trials

A trial is a property of the **product**: set a `trial_period` alongside `billing_cycle` when creating it. The customer's card is saved at checkout but nothing is charged until the trial ends.

```php
$product = Bachs::createProduct([
    'name' => 'Pro Plan',
    'price' => ['price_type' => 'fixed', 'amount' => '10.00'],
    'billing_cycle' => ['interval' => 'month', 'frequency' => 1],
    'trial_period' => ['interval' => 'day', 'frequency' => 14], // 14-day trial
]);
```

Checking out for that product creates the subscription in `trialing` status with no charge, and schedules the first charge for `trial_end`. Nothing else to do — Bachs bills the first cycle automatically when the trial ends.

To extend or end a trial on an *existing* subscription, use the `trial_end` field:

```php
// Extend (or start) the trial — postpones billing
Bachs::extendSubscriptionTrial('sub_1a2b3c4d5e6f', '2026-08-10T12:00:00Z');

// End the trial right now — bills the first cycle immediately
Bachs::endSubscriptionTrial('sub_1a2b3c4d5e6f');
```

A future `trial_end` extends the trial (this even works on an `active` subscription, which becomes `trialing` again). Ending a trial early is only valid while the subscription is actually `trialing`.

> **Note:** Bachs trials are in beta; behavior may change upstream.

## Proration

When a subscription's plan changes mid-cycle, there's an unused portion of the period already paid for. Bachs prorates by the exact time remaining and settles it according to the `proration_behavior` you pass to `changeSubscriptionPlan()` / `updateSubscription()`:

| Behavior | What happens |
|---|---|
| `invoice_now` (default) | Applies immediately; an upgrade is charged now on a one-off invoice, a downgrade becomes credit. |
| `next_cycle` | Applies immediately, but the price difference is rolled into the next renewal invoice instead of being charged now. |
| `none` | The plan changes with no proration — no charge, no credit. |

Upgrades are billed for the remaining time on the new plan; downgrades are **always** turned into customer credit (never refunded to the card), which Bachs draws down automatically against the customer's future invoices before charging their card again.

```php
Bachs::changeSubscriptionPlan('sub_1a2b3c4d5e6f', 'prod_premium', 'next_cycle');
```

## Failed payments & payment recovery

If a renewal charge fails, Bachs doesn't cancel the subscription immediately. It moves to `past_due` and runs an automated recovery (dunning) flow: three retries — after 1 day, then 3 days, then 5 days — plus an email to the customer with a hosted link to update their card.

- A successful retry (or card update) moves the subscription back to `active`.
- If all retries fail, recovery is exhausted and the subscription either becomes `canceled` (with reason `payment_failed`) or `unpaid`, depending on your Bachs dashboard settings.

You don't need to poll for this — listen for the webhook events below and react to status changes as they happen.

## Calling other endpoints

For an endpoint the package doesn't have a method for, use `request()` with the HTTP method, the path (relative to `BACHS_BASE_URL`) and any data. GET data is sent as query parameters; for other methods it's sent as JSON:

```php
$response = Bachs::request('GET', '/path', ['limit' => 20]);

$response = Bachs::withIdempotencyKey('operation-123')
    ->request('POST', '/path', ['key' => 'value']);
```

It returns the decoded JSON as an array (empty if the response has no JSON array or object), and follows the same error, retry and idempotency rules described below. In GET data, pass booleans as the strings `'true'` and `'false'`; unlike the list methods, `request()` doesn't convert them for you. To walk every page of a list endpoint, use [`paginate()`](#pagination) instead.

## Errors, retries & idempotency

### Errors

Any non-2xx response throws an exception instead of returning the error body (this [changed in v2](#upgrading-from-v1-to-v2)). API and network exceptions all extend `Kodedjackson\Bachs\Exceptions\BachsException`. Invalid arguments, such as a seat count below 1, throw PHP's `InvalidArgumentException` instead, so catching `BachsException` won't catch them.

| Exception | When | Useful properties |
|---|---|---|
| `ApiException` | Bachs returned a 4xx/5xx | `statusCode`, `errorCode`, `fieldErrors`, `docUrl`, `details`, `requestId`, `retryAfter`, `body`, `outcomeUnknown` |
| `NetworkException` | No response (DNS, connection, TLS) | `outcomeUnknown` |
| `TimeoutException` | The request ran past `BACHS_TIMEOUT` (extends `NetworkException`) | `outcomeUnknown` |

Branch on `errorCode` (stable, e.g. `VALIDATION_ERROR`, `NOT_FOUND`), not on the message:

```php
use Kodedjackson\Bachs\Exceptions\ApiException;

try {
    $subscription = Bachs::getSubscription($id);
} catch (ApiException $e) {
    if ($e->errorCode === 'NOT_FOUND') {
        abort(404);
    }

    throw $e;
}
```

Quote `$e->requestId` when you contact Bachs support.

### Retries

Reads (GET) are retried up to `BACHS_MAX_RETRIES` times after a network error or a 429/500/502/503/504, waiting 0.5s, then 1s, and so on, or as long as the `Retry-After` header asks (capped at 60s). 4xx errors are never retried.

Writes (POST, PATCH, DELETE) are sent **once**. If a write fails with a 5xx or never gets a response, `outcomeUnknown` is `true`: the write may still have happened. Look it up first (for example, retrieve the checkout session), and if you do repeat it, use the **same** idempotency key.

```php
Bachs::withTimeout(10)->getSubscription($id);    // per-call timeout
Bachs::withMaxRetries(0)->listSubscriptions();   // per-call retry budget
```

### Idempotency keys

Send an `Idempotency-Key` on POST and PATCH requests so a retried write isn't applied twice. Bachs caches the successful response for 24 hours and replays it for a repeat of the same request. Use one key per business operation and store it with that operation:

```php
$session = Bachs::withIdempotencyKey("checkout-order-{$order->id}")
    ->createCheckoutSession([...]);
```

`withIdempotencyKey()`, `withTimeout()` and `withMaxRetries()` return a copy of the client, so they never affect other calls. Reusing a key with a different body returns a `409` `IDEMPOTENCY_CONFLICT`.

## Handling Webhooks

Bachs recommends never relying on the browser redirect to fulfill an order or grant/revoke access. Instead, listen for webhooks.

This package automatically exposes a secure webhook endpoint at `POST /bachs/webhook`. It verifies the cryptographic signature of every incoming request and dispatches native Laravel events.

### Step 1: Configure your Dashboard

In your Bachs developer portal, set your webhook URL to:
`https://yourdomain.com/bachs/webhook`

Subscribe to the events you care about (see the table below), and paste the endpoint's signing secret into your `.env` file as `BACHS_WEBHOOK_SECRET`.

### Step 2: Verification

Every delivery is signed with HMAC-SHA256 over `"{timestamp}.{raw_body}"` using your webhook secret. The package checks `X-Bachs-Signature-V2` (`t={timestamp},v1={signature}`) when present, and falls back to the older `X-Bachs-Timestamp` + `X-Bachs-Signature` pair. It rejects the request if no signature matches or the timestamp is more than `BACHS_WEBHOOK_TOLERANCE` seconds off. You don't need to do anything beyond setting `BACHS_WEBHOOK_SECRET`.

**Rotating the secret:** after you rotate in the dashboard, Bachs signs every delivery with both the old and the new secret for 24 hours, and the V2 header carries both signatures. The package accepts a match on either one, so you can deploy the new `BACHS_WEBHOOK_SECRET` at any point in that window without dropping deliveries.

**Responses:** the endpoint answers `400`/`401` for a delivery it refuses (bad signature, stale timestamp, invalid JSON), and Bachs doesn't retry those. If one of your listeners throws, the exception is reported and the endpoint answers `500`, so Bachs retries the delivery (up to 5 tries over about 80 minutes). Bachs counts any response slower than 10 seconds as a failure, so queue slow work in your listeners.

**Duplicates:** Bachs delivers at least once. An event whose `id` was already handled successfully is acknowledged with `200` without firing your listeners again. Handled ids are kept in the cache for `BACHS_WEBHOOK_DEDUPE_TTL` seconds. A delivery whose listener failed isn't recorded, so its retry is processed normally.

### Step 3: Listen for events

Each webhook type is dispatched as its own Laravel event, carrying the payload's `data` object:

| Webhook type | Event class | Property |
|---|---|---|
| `checkout.completed` | `Kodedjackson\Bachs\Events\CheckoutCompleted` | `$checkout` |
| `checkout.expired` | `Kodedjackson\Bachs\Events\CheckoutExpired` | `$checkout` |
| `customer.created` | `Kodedjackson\Bachs\Events\CustomerCreated` | `$customer` |
| `customer.updated` | `Kodedjackson\Bachs\Events\CustomerUpdated` | `$customer` |
| `collection.succeeded` | `Kodedjackson\Bachs\Events\CollectionSucceeded` | `$paymentData` |
| `customer.subscription.created` | `Kodedjackson\Bachs\Events\SubscriptionCreated` | `$subscription` |
| `customer.subscription.updated` | `Kodedjackson\Bachs\Events\SubscriptionUpdated` | `$subscription` |
| `customer.subscription.deleted` | `Kodedjackson\Bachs\Events\SubscriptionCanceled` | `$subscription` |
| `invoice.created` | `Kodedjackson\Bachs\Events\InvoiceCreated` | `$invoice` |
| `invoice.paid` | `Kodedjackson\Bachs\Events\InvoicePaid` | `$invoice` |
| `invoice.payment_failed` | `Kodedjackson\Bachs\Events\InvoicePaymentFailed` | `$invoice` |

Listen for them in your application (e.g., inside `EventServiceProvider` or a dedicated listener):

```php
use Illuminate\Support\Facades\Event;
use Kodedjackson\Bachs\Events\CollectionSucceeded;
use Kodedjackson\Bachs\Events\SubscriptionCanceled;
use Kodedjackson\Bachs\Events\SubscriptionCreated;
use Kodedjackson\Bachs\Events\InvoicePaid;
use Kodedjackson\Bachs\Events\InvoicePaymentFailed;

// A one-off payment succeeded
Event::listen(function (CollectionSucceeded $event) {
    $data = $event->paymentData;

    // Order::where('checkout_id', $data['checkout_id'])->update(['status' => 'paid']);
});

// A subscription started (fires with status "trialing" or "active")
Event::listen(function (SubscriptionCreated $event) {
    $subscription = $event->subscription;

    // User::where('customer_id', $subscription['customer']['customer_id'])
    //     ->update(['subscription_id' => $subscription['id'], 'plan_status' => $subscription['status']]);
});

// A renewal (or the first post-trial charge, or a recovery retry) succeeded
Event::listen(function (InvoicePaid $event) {
    // Grant/extend access based on $event->invoice
});

// A renewal charge failed — subscription is now past_due
Event::listen(function (InvoicePaymentFailed $event) {
    // Optionally notify the customer; Bachs already emails them a card-update link
});

// The subscription reached the terminal "canceled" status
Event::listen(function (SubscriptionCanceled $event) {
    // Revoke access
});
```

Treat these webhooks — not the checkout redirect — as the source of truth for granting and revoking access.

### Every other event type

Every verified delivery, including the types above, also fires `Kodedjackson\Bachs\Events\WebhookReceived`. Use it for event types the package doesn't have a dedicated class for yet (refunds, disputes, payouts, and so on):

```php
use Kodedjackson\Bachs\Events\WebhookReceived;

Event::listen(function (WebhookReceived $event) {
    // $event->type    e.g. "refund.paid"
    // $event->data    the payload's "data" object
    // $event->payload the full payload (id, type, created_at, data)
    // $event->id      the event id (evt_...)

    if ($event->type === 'refund.paid') {
        // ...
    }
});
```

### Testing your own listeners

`WebhookSignature::headers()` builds correctly signed headers, so feature tests can post real deliveries to your app:

```php
use Kodedjackson\Bachs\Webhooks\WebhookSignature;

$body = json_encode(['id' => 'evt_test', 'type' => 'invoice.paid', 'data' => [/* ... */]]);

$this->call('POST', '/bachs/webhook', [], [], [], [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_X_BACHS_SIGNATURE_V2' => WebhookSignature::headers($body, config('bachs.webhook_secret'))['X-Bachs-Signature-V2'],
], $body)->assertOk();
```

To receive real sandbox events on your machine, use the Bachs CLI: `bachs listen --forward-to localhost:8000/bachs/webhook`.

## Upgrading from v1 to v2

### API errors now throw exceptions (breaking)

In v1, `createCheckoutSession()` and `createProduct()` returned the decoded error body when Bachs responded with an error. In v2, any non-2xx response throws an `ApiException`. Replace checks on the returned array with a `try`/`catch`:

```php
use Kodedjackson\Bachs\Exceptions\ApiException;

// v1
$session = Bachs::createCheckoutSession($payload);

if (! isset($session['checkout_url'])) {
    return back()->withErrors('Checkout is unavailable.');
}

// v2
try {
    $session = Bachs::createCheckoutSession($payload);
} catch (ApiException $e) {
    report($e);

    return back()->withErrors('Checkout is unavailable.');
}
```

If no response arrives, v2 throws a `NetworkException` or `TimeoutException` instead of Laravel's `ConnectionException`. Update any code that catches `ConnectionException`, and see [Errors, retries & idempotency](#errors-retries--idempotency) before repeating a failed write.

### Default checkout URLs are now used

v1 ignored `BACHS_SUCCESS_URL` and `BACHS_CANCEL_URL`. In v2, `createCheckoutSession()` uses them when the payload doesn't set `success_url` or `cancel_url`. If they're already in your `.env`, check that they're correct.

### A webhook route is now registered

v2 adds `POST /bachs/webhook`, named `bachs.webhook`. Check that your app doesn't already use that path or name. To receive webhooks, set `BACHS_WEBHOOK_SECRET` and follow [Handling Webhooks](#handling-webhooks); until you set it, the endpoint rejects every delivery.

### New config options

If you published `config/bachs.php` in v1, it keeps working: the package uses its defaults, including the new environment variables, for any options missing from your file. To customize the new options in that file, copy them from the package's `config/bachs.php`.

## Testing

The package ships its own PHPUnit test suite (built on [Orchestra Testbench](https://packagist.org/packages/orchestra/testbench)), covering the client's HTTP calls (via `Http::fake()`), error handling, retries and idempotency keys, webhook signature verification (V1 and V2, including secret rotation), deduplication, event dispatch for every webhook type, and the service provider's bindings/routes.

```bash
composer install
composer test
```

## Security Vulnerabilities

Please don't report security issues in the public issue tracker. Instead, email them to [jackson@celoxtech.com](mailto:jackson@celoxtech.com).

## License

The MIT License (MIT).
