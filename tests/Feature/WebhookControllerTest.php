<?php

namespace Kodedjackson\Bachs\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Kodedjackson\Bachs\Events\CollectionSucceeded;
use Kodedjackson\Bachs\Events\InvoiceCreated;
use Kodedjackson\Bachs\Events\InvoicePaid;
use Kodedjackson\Bachs\Events\InvoicePaymentFailed;
use Kodedjackson\Bachs\Events\SubscriptionCanceled;
use Kodedjackson\Bachs\Events\SubscriptionCreated;
use Kodedjackson\Bachs\Events\SubscriptionUpdated;
use Kodedjackson\Bachs\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class WebhookControllerTest extends TestCase
{
    public function test_it_rejects_a_request_missing_the_signature_headers(): void
    {
        $response = $this->postJson('/bachs/webhook', ['type' => 'collection.succeeded', 'data' => []]);

        $response->assertStatus(400);
    }

    public function test_it_rejects_an_invalid_signature(): void
    {
        $response = $this->postWebhook(
            payload: ['type' => 'collection.succeeded', 'data' => ['checkout_id' => 'cs_1']],
            signatureOverride: 'not-the-real-signature',
        );

        $response->assertStatus(401);
    }

    public function test_it_rejects_a_stale_timestamp(): void
    {
        $response = $this->postWebhook(
            payload: ['type' => 'collection.succeeded', 'data' => []],
            timestamp: time() - 3600, // an hour old, outside the default 300s tolerance
        );

        $response->assertStatus(400);
    }

    public function test_it_accepts_a_valid_signature_and_dispatches_collection_succeeded(): void
    {
        Event::fake([CollectionSucceeded::class]);

        $response = $this->postWebhook([
            'type' => 'collection.succeeded',
            'data' => ['checkout_id' => 'cs_1', 'amount' => '42.00', 'status' => 'SUCCEEDED'],
        ]);

        $response->assertOk();

        Event::assertDispatched(
            CollectionSucceeded::class,
            fn (CollectionSucceeded $event) => $event->paymentData['checkout_id'] === 'cs_1'
        );
    }

    public static function subscriptionAndInvoiceEvents(): array
    {
        return [
            'subscription created' => ['customer.subscription.created', SubscriptionCreated::class],
            'subscription updated' => ['customer.subscription.updated', SubscriptionUpdated::class],
            'subscription deleted/canceled' => ['customer.subscription.deleted', SubscriptionCanceled::class],
            'invoice created' => ['invoice.created', InvoiceCreated::class],
            'invoice paid' => ['invoice.paid', InvoicePaid::class],
            'invoice payment failed' => ['invoice.payment_failed', InvoicePaymentFailed::class],
        ];
    }

    #[DataProvider('subscriptionAndInvoiceEvents')]
    public function test_it_dispatches_the_matching_event_for_each_webhook_type(string $webhookType, string $eventClass): void
    {
        Event::fake([$eventClass]);

        $response = $this->postWebhook([
            'type' => $webhookType,
            'data' => ['id' => 'sub_1a2b3c4d5e6f', 'status' => 'active'],
        ]);

        $response->assertOk();
        Event::assertDispatched($eventClass);
    }

    public function test_it_acknowledges_but_ignores_an_event_type_it_does_not_recognize(): void
    {
        Event::fake();

        $response = $this->postWebhook(['type' => 'account.updated', 'data' => []]);

        $response->assertOk();
        Event::assertNotDispatched(SubscriptionCreated::class);
        Event::assertNotDispatched(CollectionSucceeded::class);
    }

    public function test_it_uses_at_least_once_delivery_ids_safely_dispatching_twice(): void
    {
        // Bachs guarantees at-least-once delivery; the package doesn't dedupe
        // on its own, so the same signed payload dispatches the event each time
        // it's delivered. Consumers that need idempotency should dedupe on the
        // event's own "id" field.
        Event::fake([CollectionSucceeded::class]);

        $payload = ['id' => 'evt_1', 'type' => 'collection.succeeded', 'data' => ['checkout_id' => 'cs_1']];

        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk();

        Event::assertDispatchedTimes(CollectionSucceeded::class, 2);
    }
}
