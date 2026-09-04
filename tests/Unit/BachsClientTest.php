<?php

namespace Kodedjackson\Bachs\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Kodedjackson\Bachs\Facades\Bachs;
use Kodedjackson\Bachs\Tests\TestCase;

class BachsClientTest extends TestCase
{
    public function test_it_creates_a_checkout_session(): void
    {
        Http::fake([
            '*/checkout-sessions' => Http::response([
                'checkout_url' => 'https://checkout.bachs.io/cs_test123',
            ]),
        ]);

        $session = Bachs::createCheckoutSession([
            'pricing' => ['currency' => 'USD', 'amount' => '42.00'],
            'customer' => ['email' => 'jane@example.com', 'name' => 'Jane Doe'],
            'success_url' => 'https://example.com/thanks',
            'cancel_url' => 'https://example.com/cart',
        ]);

        $this->assertSame('https://checkout.bachs.io/cs_test123', $session['checkout_url']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://sandbox-api.bachs.io/v1/checkout-sessions'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer sk_sandbox_test')
                && $request['pricing']['amount'] === '42.00';
        });
    }

    public function test_it_creates_a_product_and_falls_back_to_the_configured_currency(): void
    {
        Http::fake(['*/products' => Http::response(['id' => 'prod_abc123'])]);

        Bachs::createProduct([
            'name' => 'Pro Plan',
            'price' => ['price_type' => 'fixed', 'amount' => '29.00'],
            'billing_cycle' => ['interval' => 'month', 'frequency' => 1],
        ]);

        Http::assertSent(fn (Request $request) => $request['price']['currency'] === 'USD');
    }

    public function test_it_does_not_override_an_explicit_product_currency(): void
    {
        Http::fake(['*/products' => Http::response(['id' => 'prod_abc123'])]);

        Bachs::createProduct([
            'name' => 'Pro Plan',
            'price' => ['price_type' => 'fixed', 'amount' => '29.00', 'currency' => 'EUR'],
        ]);

        Http::assertSent(fn (Request $request) => $request['price']['currency'] === 'EUR');
    }

    public function test_it_creates_a_product_with_a_trial_period_untouched(): void
    {
        Http::fake(['*/products' => Http::response(['id' => 'prod_abc123'])]);

        Bachs::createProduct([
            'name' => 'Pro Plan',
            'price' => ['price_type' => 'fixed', 'amount' => '10.00'],
            'billing_cycle' => ['interval' => 'month', 'frequency' => 1],
            'trial_period' => ['interval' => 'day', 'frequency' => 14],
        ]);

        Http::assertSent(fn (Request $request) => $request['trial_period'] === ['interval' => 'day', 'frequency' => 14]);
    }

    public function test_it_lists_subscriptions_with_query_params(): void
    {
        Http::fake(['*/subscriptions*' => Http::response(['items' => [], 'pagination' => []])]);

        Bachs::listSubscriptions(['status' => 'active', 'limit' => 10]);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'GET'
                && str_contains($request->url(), '/subscriptions')
                && $request['status'] === 'active'
                && $request['limit'] === 10;
        });
    }

    public function test_it_gets_a_single_subscription(): void
    {
        Http::fake([
            '*/subscriptions/sub_1a2b3c' => Http::response(['id' => 'sub_1a2b3c', 'status' => 'active']),
        ]);

        $subscription = Bachs::getSubscription('sub_1a2b3c');

        $this->assertSame('sub_1a2b3c', $subscription['id']);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'GET'
                && $request->url() === 'https://sandbox-api.bachs.io/v1/subscriptions/sub_1a2b3c';
        });
    }

    public function test_it_sends_a_raw_update_to_a_subscription(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['id' => 'sub_1a2b3c'])]);

        Bachs::updateSubscription('sub_1a2b3c', ['metadata' => ['foo' => 'bar']]);

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['metadata']['foo'] === 'bar');
    }

    public function test_it_changes_a_subscription_plan_with_the_given_proration_behavior(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['id' => 'sub_1a2b3c'])]);

        Bachs::changeSubscriptionPlan('sub_1a2b3c', 'prod_premium', 'next_cycle');

        Http::assertSent(function (Request $request) {
            return $request->method() === 'PATCH'
                && $request['product_id'] === 'prod_premium'
                && $request['proration_behavior'] === 'next_cycle';
        });
    }

    public function test_it_defaults_the_proration_behavior_to_invoice_now(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['id' => 'sub_1a2b3c'])]);

        Bachs::changeSubscriptionPlan('sub_1a2b3c', 'prod_premium');

        Http::assertSent(fn (Request $request) => $request['proration_behavior'] === 'invoice_now');
    }

    public function test_it_extends_a_subscription_trial(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['status' => 'trialing'])]);

        Bachs::extendSubscriptionTrial('sub_1a2b3c', '2026-08-10T12:00:00Z');

        Http::assertSent(function (Request $request) {
            return $request->method() === 'PATCH'
                && $request['trial_end'] === '2026-08-10T12:00:00Z'
                && ! array_key_exists('product_id', $request->data());
        });
    }

    public function test_it_accepts_a_datetime_when_extending_a_trial(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['status' => 'trialing'])]);

        $trialEnd = new \DateTimeImmutable('2026-08-10T12:00:00Z');

        Bachs::extendSubscriptionTrial('sub_1a2b3c', $trialEnd);

        Http::assertSent(fn (Request $request) => $request['trial_end'] === $trialEnd->format(\DateTimeInterface::ATOM));
    }

    public function test_it_ends_a_subscription_trial_immediately(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['status' => 'active'])]);

        Bachs::endSubscriptionTrial('sub_1a2b3c');

        Http::assertSent(function (Request $request) {
            $trialEnd = $request['trial_end'];

            return $trialEnd !== null && strtotime($trialEnd) <= time() + 5;
        });
    }

    public function test_it_updates_the_subscription_payment_method(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['status' => 'active'])]);

        Bachs::updateSubscriptionPaymentMethod('sub_1a2b3c', 'pm_9f8e7d6c5b');

        Http::assertSent(fn (Request $request) => $request['payment_method_id'] === 'pm_9f8e7d6c5b');
    }

    public function test_it_updates_subscription_metadata(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['status' => 'active'])]);

        Bachs::updateSubscriptionMetadata('sub_1a2b3c', ['plan_tier' => 'pro']);

        Http::assertSent(fn (Request $request) => $request['metadata'] === ['plan_tier' => 'pro']);
    }

    public function test_it_cancels_a_subscription_at_period_end_with_a_reason(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['status' => 'active', 'cancel_at_period_end' => true])]);

        Bachs::cancelSubscriptionAtPeriodEnd('sub_1a2b3c', 'Customer requested');

        Http::assertSent(function (Request $request) {
            return $request->method() === 'DELETE'
                && $request['cancel_at_period_end'] === true
                && $request['reason'] === 'Customer requested';
        });
    }

    public function test_it_cancels_a_subscription_immediately_and_omits_a_null_reason(): void
    {
        Http::fake(['*/subscriptions/sub_1a2b3c' => Http::response(['status' => 'canceled'])]);

        Bachs::cancelSubscriptionImmediately('sub_1a2b3c');

        Http::assertSent(function (Request $request) {
            return $request->method() === 'DELETE'
                && $request['cancel_at_period_end'] === false
                && ! array_key_exists('reason', $request->data());
        });
    }
}
