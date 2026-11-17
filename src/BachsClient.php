<?php

namespace Kodedjackson\Bachs;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Sleep;
use Kodedjackson\Bachs\Exceptions\ApiException;
use Kodedjackson\Bachs\Exceptions\NetworkException;
use Kodedjackson\Bachs\Exceptions\TimeoutException;

class BachsClient
{
    /**
     * Statuses a read is retried on. Writes are never retried automatically.
     */
    protected const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    protected string $secretKey;
    protected string $baseUrl;
    protected int $timeout;
    protected int $maxRetries;
    protected ?string $idempotencyKey = null;

    public function __construct(string $secretKey, string $baseUrl, int $timeout = 30, int $maxRetries = 2)
    {
        $this->secretKey = $secretKey;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
        $this->maxRetries = max(0, $maxRetries);
    }

    /**
     * Return a copy of the client that sends this Idempotency-Key on its POST
     * and PATCH requests. Use one key per business operation (e.g.
     * "checkout-order-123") and reuse it when retrying that same operation.
     */
    public function withIdempotencyKey(string $key): static
    {
        $clone = clone $this;
        $clone->idempotencyKey = $key;

        return $clone;
    }

    /**
     * Return a copy of the client with a different timeout, in seconds.
     */
    public function withTimeout(int $seconds): static
    {
        $clone = clone $this;
        $clone->timeout = $seconds;

        return $clone;
    }

    /**
     * Return a copy of the client with a different read-retry budget.
     */
    public function withMaxRetries(int $retries): static
    {
        $clone = clone $this;
        $clone->maxRetries = max(0, $retries);

        return $clone;
    }

    /**
     * Create a hosted checkout session (Raw amount or Product Cart).
     *
     * success_url and cancel_url fall back to config('bachs.success_url') and
     * config('bachs.cancel_url') when omitted.
     */
    public function createCheckoutSession(array $payload): array
    {
        foreach (['success_url', 'cancel_url'] as $key) {
            if (! isset($payload[$key]) && ($default = config("bachs.{$key}"))) {
                $payload[$key] = $default;
            }
        }

        return $this->request('POST', '/checkout-sessions', $payload);
    }

    /**
     * Retrieve a checkout session, e.g. to show its status on your success
     * page. Fulfil orders from webhooks, not from this call.
     */
    public function getCheckoutSession(string $checkoutId): array
    {
        return $this->request('GET', "/checkout-sessions/{$checkoutId}");
    }

    /*
    |--------------------------------------------------------------------------
    | Products
    |--------------------------------------------------------------------------
    */

    /**
     * Create a new product with pricing.
     */
    public function createProduct(array $payload): array
    {
        // Fall back to default currency if not provided in the payload
        if (isset($payload['price']) && ! isset($payload['price']['currency'])) {
            $payload['price']['currency'] = config('bachs.currency', 'USD');
        }

        return $this->request('POST', '/products', $payload);
    }

    /**
     * Retrieve a product.
     */
    public function getProduct(string $productId): array
    {
        return $this->request('GET', "/products/{$productId}");
    }

    /**
     * Update a product. Send only the fields you want to change.
     */
    public function updateProduct(string $productId, array $payload): array
    {
        return $this->request('PATCH', "/products/{$productId}", $payload);
    }

    /**
     * List one page of products. Query: 'limit', 'cursor', 'include_archived'.
     */
    public function listProducts(array $query = []): array
    {
        return $this->request('GET', '/products', $this->normalizeQuery($query));
    }

    /**
     * Lazily iterate every product, fetching pages as needed.
     */
    public function allProducts(array $query = []): LazyCollection
    {
        return $this->paginate('/products', $query);
    }

    /**
     * Archive a product: it can no longer be sold in new checkouts. Existing
     * subscriptions keep billing.
     */
    public function archiveProduct(string $productId): array
    {
        return $this->request('POST', "/products/{$productId}/archive");
    }

    /**
     * Make an archived product sellable again.
     */
    public function unarchiveProduct(string $productId): array
    {
        return $this->request('POST', "/products/{$productId}/unarchive");
    }

    /*
    |--------------------------------------------------------------------------
    | Customers
    |--------------------------------------------------------------------------
    */

    /**
     * Create a customer. Requires 'email'; optional 'name', 'phone_number',
     * 'metadata', 'billing_address'.
     */
    public function createCustomer(array $payload): array
    {
        return $this->request('POST', '/customers', $payload);
    }

    /**
     * Retrieve a customer.
     */
    public function getCustomer(string $customerId): array
    {
        return $this->request('GET', "/customers/{$customerId}");
    }

    /**
     * Update a customer. Only the fields you send change, except
     * 'billing_address': sending an object replaces the whole address.
     */
    public function updateCustomer(string $customerId, array $payload): array
    {
        return $this->request('PATCH', "/customers/{$customerId}", $payload);
    }

    /**
     * List one page of customers. Query: 'limit', 'cursor', 'offset',
     * 'search' (matches email or name).
     */
    public function listCustomers(array $query = []): array
    {
        return $this->request('GET', '/customers', $this->normalizeQuery($query));
    }

    /**
     * Lazily iterate every customer, fetching pages as needed.
     */
    public function allCustomers(array $query = []): LazyCollection
    {
        return $this->paginate('/customers', $query);
    }

    /**
     * Find a customer by exact email address, or null when none exists.
     */
    public function findCustomerByEmail(string $email): ?array
    {
        foreach ($this->allCustomers(['search' => $email]) as $customer) {
            if (strcasecmp((string) ($customer['email'] ?? ''), $email) === 0) {
                return $customer;
            }
        }

        return null;
    }

    /**
     * Create a short-lived customer portal session. Returns ['id', 'url'].
     * The URL is a credential: redirect to it, never log or store it.
     */
    public function createCustomerPortalSession(string $customerId): array
    {
        return $this->request('POST', "/customers/{$customerId}/portal-sessions");
    }

    /**
     * Get a fresh customer portal URL, ready to redirect to.
     */
    public function customerPortalUrl(string $customerId): string
    {
        return (string) $this->createCustomerPortalSession($customerId)['url'];
    }

    /*
    |--------------------------------------------------------------------------
    | Subscriptions
    |--------------------------------------------------------------------------
    */

    /**
     * List one page of subscriptions, newest first. Filter with $query
     * (e.g. 'customer_id', 'status', 'limit', 'cursor').
     */
    public function listSubscriptions(array $query = []): array
    {
        return $this->request('GET', '/subscriptions', $this->normalizeQuery($query));
    }

    /**
     * Lazily iterate every subscription matching $query, fetching pages as needed.
     */
    public function allSubscriptions(array $query = []): LazyCollection
    {
        return $this->paginate('/subscriptions', $query);
    }

    /**
     * Retrieve a single subscription.
     */
    public function getSubscription(string $subscriptionId): array
    {
        return $this->request('GET', "/subscriptions/{$subscriptionId}");
    }

    /**
     * Update a subscription. Send exactly one intent per call: 'product_id'
     * (change plan), 'trial_end' (move the trial), 'payment_method_id'
     * (swap the card), or 'metadata'. Combining intents returns a 400 from Bachs.
     */
    public function updateSubscription(string $subscriptionId, array $payload): array
    {
        return $this->request('PATCH', "/subscriptions/{$subscriptionId}", $payload);
    }

    /**
     * Cancel a subscription. Pass 'cancel_at_period_end' => true to let it run
     * out the period already paid for, or omit/false to cancel immediately.
     */
    public function cancelSubscription(string $subscriptionId, array $payload = []): array
    {
        return $this->request('DELETE', "/subscriptions/{$subscriptionId}", $payload);
    }

    /**
     * Move a subscription to a different product (plan).
     *
     * @param string $prorationBehavior 'invoice_now' (settle immediately, the
     *   default), 'next_cycle' (roll the difference into the next renewal),
     *   or 'none' (no proration). See the Bachs proration docs.
     */
    public function changeSubscriptionPlan(string $subscriptionId, string $productId, string $prorationBehavior = 'invoice_now'): array
    {
        return $this->updateSubscription($subscriptionId, [
            'product_id' => $productId,
            'proration_behavior' => $prorationBehavior,
        ]);
    }

    /**
     * Set the total seat count on a per-seat subscription. $seats is the new
     * total, not the number to add. Removing seats always becomes credit,
     * whatever $prorationBehavior says. Subscriptions with more than one
     * priced item need $subscriptionItemId.
     */
    public function updateSubscriptionSeats(
        string $subscriptionId,
        int $seats,
        string $prorationBehavior = 'invoice_now',
        ?string $subscriptionItemId = null,
    ): array {
        if ($seats < 1) {
            throw new \InvalidArgumentException('A subscription needs at least 1 seat.');
        }

        return $this->updateSubscription($subscriptionId, array_filter([
            'seats' => $seats,
            'proration_behavior' => $prorationBehavior,
            'subscription_item_id' => $subscriptionItemId,
        ], fn ($value) => $value !== null));
    }

    /**
     * Add or extend a subscription's trial. Accepts anything Carbon can parse,
     * or a pre-formatted ISO-8601 string.
     */
    public function extendSubscriptionTrial(string $subscriptionId, string|\DateTimeInterface $trialEnd): array
    {
        $trialEnd = $trialEnd instanceof \DateTimeInterface
            ? $trialEnd->format(\DateTimeInterface::ATOM)
            : $trialEnd;

        return $this->updateSubscription($subscriptionId, [
            'trial_end' => $trialEnd,
        ]);
    }

    /**
     * End a subscription's trial right now: it becomes active and Bachs
     * bills the first cycle immediately. Only valid while trialing.
     */
    public function endSubscriptionTrial(string $subscriptionId): array
    {
        return $this->updateSubscription($subscriptionId, [
            'trial_end' => now()->toAtomString(),
        ]);
    }

    /**
     * Point a subscription at a different saved payment method.
     */
    public function updateSubscriptionPaymentMethod(string $subscriptionId, string $paymentMethodId): array
    {
        return $this->updateSubscription($subscriptionId, [
            'payment_method_id' => $paymentMethodId,
        ]);
    }

    /**
     * Merge key-value metadata into a subscription (up to 20 keys). Send a key
     * with an empty string to remove it.
     */
    public function updateSubscriptionMetadata(string $subscriptionId, array $metadata): array
    {
        return $this->updateSubscription($subscriptionId, [
            'metadata' => $metadata,
        ]);
    }

    /**
     * Cancel a subscription at the end of the period the customer already
     * paid for. Access continues uninterrupted until then.
     */
    public function cancelSubscriptionAtPeriodEnd(string $subscriptionId, ?string $reason = null): array
    {
        return $this->cancelSubscription($subscriptionId, array_filter([
            'cancel_at_period_end' => true,
            'reason' => $reason,
        ], fn ($value) => $value !== null));
    }

    /**
     * Cancel a subscription immediately.
     */
    public function cancelSubscriptionImmediately(string $subscriptionId, ?string $reason = null): array
    {
        return $this->cancelSubscription($subscriptionId, array_filter([
            'cancel_at_period_end' => false,
            'reason' => $reason,
        ], fn ($value) => $value !== null));
    }

    /**
     * Send a request to the Bachs API and return the decoded JSON body.
     *
     * Reads (GET) are retried on network failures and 429/5xx responses,
     * honouring Retry-After. Writes are sent once; a failed write throws with
     * $outcomeUnknown set when it may still have been applied.
     *
     * @throws ApiException     The API returned a non-2xx response.
     * @throws NetworkException No response was received (TimeoutException on timeout).
     */
    public function request(string $method, string $path, array $data = []): array
    {
        $method = strtoupper($method);
        $isWrite = $method !== 'GET';
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $attempts = $isWrite ? 1 : $this->maxRetries + 1;

        for ($attempt = 1; ; $attempt++) {
            $isLastAttempt = $attempt >= $attempts;

            try {
                // Like Laravel's own helpers, send no body at all for an empty payload.
                $options = $data === [] ? [] : [$method === 'GET' ? 'query' : 'json' => $data];
                $response = $this->pendingRequest($method)->send($method, $url, $options);
            } catch (ConnectionException $e) {
                if (! $isLastAttempt) {
                    $this->backoff($attempt);

                    continue;
                }

                throw $this->networkException($e, $isWrite);
            }

            if ($response->successful()) {
                $json = $response->json();

                return is_array($json) ? $json : [];
            }

            if (! $isLastAttempt && in_array($response->status(), self::RETRYABLE_STATUSES, true)) {
                $this->backoff($attempt, $response->header('Retry-After'));

                continue;
            }

            throw ApiException::fromResponse($response, $isWrite);
        }
    }

    /**
     * Walk a cursor-paginated list endpoint lazily, yielding each item.
     * The next page is only fetched once the current one is consumed.
     */
    public function paginate(string $path, array $query = []): LazyCollection
    {
        return LazyCollection::make(function () use ($path, $query) {
            $query = $this->normalizeQuery($query);
            unset($query['offset']);
            $query['limit'] ??= 100;

            do {
                $page = $this->request('GET', $path, $query);

                foreach ($page['items'] ?? [] as $item) {
                    yield $item;
                }

                $cursor = $page['pagination']['next_cursor'] ?? null;
                $hasMore = ($page['pagination']['has_more'] ?? false) && $cursor;
                $query['cursor'] = $cursor;
            } while ($hasMore);
        });
    }

    /**
     * Send booleans as "true"/"false"; PHP would otherwise send 1/"".
     */
    protected function normalizeQuery(array $query): array
    {
        return array_map(fn ($value) => is_bool($value) ? ($value ? 'true' : 'false') : $value, $query);
    }

    protected function pendingRequest(string $method): PendingRequest
    {
        $request = Http::withToken($this->secretKey)
            ->acceptJson()
            ->timeout($this->timeout);

        if ($this->idempotencyKey !== null && in_array($method, ['POST', 'PATCH'], true)) {
            $request->withHeaders(['Idempotency-Key' => $this->idempotencyKey]);
        }

        return $request;
    }

    /**
     * Wait before the next retry: Retry-After when given (capped at 60s),
     * otherwise 0.5s, 1s, 2s, ...
     */
    protected function backoff(int $attempt, ?string $retryAfter = null): void
    {
        $milliseconds = is_numeric($retryAfter)
            ? min((int) $retryAfter, 60) * 1000
            : (int) (500 * (2 ** ($attempt - 1)));

        if (class_exists(Sleep::class)) {
            Sleep::for($milliseconds)->milliseconds();
        } else {
            usleep($milliseconds * 1000);
        }
    }

    protected function networkException(ConnectionException $e, bool $isWrite): NetworkException
    {
        $message = $e->getMessage();
        $isTimeout = str_contains($message, 'cURL error 28') || stripos($message, 'timed out') !== false;

        return $isTimeout
            ? new TimeoutException("Bachs API request timed out: {$message}", $isWrite, $e)
            : new NetworkException("Could not reach the Bachs API: {$message}", $isWrite, $e);
    }
}
