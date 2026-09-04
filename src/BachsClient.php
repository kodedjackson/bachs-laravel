<?php

namespace Kodedjackson\Bachs;

use Illuminate\Support\Facades\Http;

class BachsClient
{
    protected string $secretKey;
    protected string $baseUrl;

    public function __construct(string $secretKey, string $baseUrl)
    {
        $this->secretKey = $secretKey;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /**
     * Create a hosted checkout session (Raw amount or Product Cart).
     */
    public function createCheckoutSession(array $payload): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->post("{$this->baseUrl}/checkout-sessions", $payload);

        return $response->json();
    }

    /**
     * Create a new product with pricing.
     */
    public function createProduct(array $payload): array
    {
        // Fall back to default currency if not provided in the payload
        if (isset($payload['price']) && !isset($payload['price']['currency'])) {
            $payload['price']['currency'] = config('bachs.currency', 'USD');
        }

        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->post("{$this->baseUrl}/products", $payload);

        return $response->json();
    }

    /**
     * List subscriptions, newest first. Filter with $query (e.g. 'customer_id',
     * 'status', 'limit', 'offset').
     */
    public function listSubscriptions(array $query = []): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->get("{$this->baseUrl}/subscriptions", $query);

        return $response->json();
    }

    /**
     * Retrieve a single subscription.
     */
    public function getSubscription(string $subscriptionId): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->get("{$this->baseUrl}/subscriptions/{$subscriptionId}");

        return $response->json();
    }

    /**
     * Update a subscription. Send exactly one intent per call: 'product_id'
     * (change plan), 'trial_end' (move the trial), 'payment_method_id'
     * (swap the card), or 'metadata'. Combining intents returns a 400 from Bachs.
     */
    public function updateSubscription(string $subscriptionId, array $payload): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->patch("{$this->baseUrl}/subscriptions/{$subscriptionId}", $payload);

        return $response->json();
    }

    /**
     * Cancel a subscription. Pass 'cancel_at_period_end' => true to let it run
     * out the period already paid for, or omit/false to cancel immediately.
     */
    public function cancelSubscription(string $subscriptionId, array $payload = []): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->delete("{$this->baseUrl}/subscriptions/{$subscriptionId}", $payload);

        return $response->json();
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
}