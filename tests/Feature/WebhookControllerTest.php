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
use Kodedjackson\Bachs\Events\WebhookReceived;
use Kodedjackson\Bachs\Tests\TestCase;
use Kodedjackson\Bachs\Webhooks\WebhookSignature;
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
            'checkout completed' => ['checkout.completed', \Kodedjackson\Bachs\Events\CheckoutCompleted::class],
            'checkout expired' => ['checkout.expired', \Kodedjackson\Bachs\Events\CheckoutExpired::class],
            'customer created' => ['customer.created', \Kodedjackson\Bachs\Events\CustomerCreated::class],
            'customer updated' => ['customer.updated', \Kodedjackson\Bachs\Events\CustomerUpdated::class],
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

    public function test_an_unmapped_event_type_is_dispatched_as_webhook_received_only(): void
    {
        Event::fake();

        $response = $this->postWebhook(['id' => 'evt_r1', 'type' => 'refund.paid', 'data' => ['id' => 'ref_1']]);

        $response->assertOk();
        Event::assertDispatched(WebhookReceived::class, fn (WebhookReceived $event) => $event->type === 'refund.paid'
            && $event->data === ['id' => 'ref_1']
            && $event->id === 'evt_r1'
            && $event->payload['type'] === 'refund.paid');
        Event::assertNotDispatched(SubscriptionCreated::class);
        Event::assertNotDispatched(CollectionSucceeded::class);
    }

    public function test_a_mapped_event_type_also_dispatches_webhook_received(): void
    {
        Event::fake();

        $this->postWebhook(['type' => 'invoice.paid', 'data' => ['id' => 'inv_1']])->assertOk();

        Event::assertDispatched(WebhookReceived::class);
        Event::assertDispatched(InvoicePaid::class);
    }

    public function test_a_redelivered_event_is_acknowledged_without_dispatching_again(): void
    {
        Event::fake([CollectionSucceeded::class]);

        $payload = ['id' => 'evt_1', 'type' => 'collection.succeeded', 'data' => ['checkout_id' => 'cs_1']];

        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk()->assertJson(['status' => 'Webhook already processed']);

        Event::assertDispatchedTimes(CollectionSucceeded::class, 1);
    }

    public function test_deduplication_can_be_disabled(): void
    {
        config(['bachs.webhook_dedupe' => false]);
        Event::fake([CollectionSucceeded::class]);

        $payload = ['id' => 'evt_2', 'type' => 'collection.succeeded', 'data' => []];

        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk();

        Event::assertDispatchedTimes(CollectionSucceeded::class, 2);
    }

    public function test_a_failing_listener_returns_500_so_bachs_retries_and_the_retry_is_processed(): void
    {
        $calls = 0;
        Event::listen(InvoicePaid::class, function () use (&$calls) {
            $calls++;

            if ($calls === 1) {
                throw new \RuntimeException('Database is down');
            }
        });

        $payload = ['id' => 'evt_3', 'type' => 'invoice.paid', 'data' => ['id' => 'inv_1']];

        $this->postWebhook($payload)->assertStatus(500);
        $this->postWebhook($payload)->assertOk()->assertJson(['status' => 'Webhook received successfully']);

        $this->assertSame(2, $calls);
    }

    public function test_it_accepts_a_valid_v2_signature(): void
    {
        Event::fake([CollectionSucceeded::class]);

        $body = json_encode(['type' => 'collection.succeeded', 'data' => ['checkout_id' => 'cs_v2']]);
        $timestamp = time();
        $signature = WebhookSignature::compute($timestamp, $body, self::WEBHOOK_SECRET);

        $this->postRaw($body, ['HTTP_X_BACHS_SIGNATURE_V2' => "t={$timestamp},v1={$signature}"])->assertOk();

        Event::assertDispatched(CollectionSucceeded::class);
    }

    public function test_a_v2_header_matches_any_v1_signature_during_secret_rotation(): void
    {
        Event::fake([CollectionSucceeded::class]);

        $body = json_encode(['type' => 'collection.succeeded', 'data' => []]);
        $timestamp = time();
        $oldSecretSignature = WebhookSignature::compute($timestamp, $body, 'whsec_old_secret');
        $signature = WebhookSignature::compute($timestamp, $body, self::WEBHOOK_SECRET);

        $this->postRaw($body, [
            'HTTP_X_BACHS_SIGNATURE_V2' => "t={$timestamp},v1={$oldSecretSignature},v1={$signature}",
        ])->assertOk();

        Event::assertDispatched(CollectionSucceeded::class);
    }

    public function test_it_rejects_an_invalid_v2_signature(): void
    {
        $body = json_encode(['type' => 'collection.succeeded', 'data' => []]);
        $timestamp = time();

        $this->postRaw($body, ['HTTP_X_BACHS_SIGNATURE_V2' => "t={$timestamp},v1=bogus"])->assertStatus(401);
    }

    public function test_it_rejects_a_stale_v2_timestamp(): void
    {
        $body = json_encode(['type' => 'collection.succeeded', 'data' => []]);
        $timestamp = time() - 3600;
        $signature = WebhookSignature::compute($timestamp, $body, self::WEBHOOK_SECRET);

        $this->postRaw($body, ['HTTP_X_BACHS_SIGNATURE_V2' => "t={$timestamp},v1={$signature}"])->assertStatus(400);
    }

    public function test_it_rejects_a_signed_but_malformed_json_body(): void
    {
        $body = 'not json';

        $this->postRaw($body, $this->serverHeaders(WebhookSignature::headers($body, self::WEBHOOK_SECRET)))->assertStatus(400);
    }

    protected function postRaw(string $body, array $server)
    {
        return $this->call('POST', '/bachs/webhook', [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], $body);
    }

    protected function serverHeaders(array $headers): array
    {
        $server = [];

        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $server;
    }
}
