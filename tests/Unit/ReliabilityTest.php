<?php

namespace Kodedjackson\Bachs\Tests\Unit;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Kodedjackson\Bachs\Exceptions\ApiException;
use Kodedjackson\Bachs\Exceptions\NetworkException;
use Kodedjackson\Bachs\Exceptions\TimeoutException;
use Kodedjackson\Bachs\Facades\Bachs;
use Kodedjackson\Bachs\Tests\TestCase;

class ReliabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    public function test_an_error_response_throws_an_api_exception_with_the_error_details(): void
    {
        Http::fake(['*/products' => Http::response([
            'detail' => 'Missing required field(s): name, price',
            'error_code' => 'VALIDATION_ERROR',
            'doc_url' => 'https://docs.bachs.io/api-reference/error-reference#general',
            'errors' => [['field' => 'name', 'message' => 'Required']],
        ], 400, ['X-Request-Id' => 'req_123'])]);

        try {
            Bachs::createProduct(['description' => 'no name']);
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->statusCode);
            $this->assertSame('VALIDATION_ERROR', $e->errorCode);
            $this->assertSame('Missing required field(s): name, price', $e->getMessage());
            $this->assertSame('name', $e->fieldErrors[0]['field']);
            $this->assertSame('https://docs.bachs.io/api-reference/error-reference#general', $e->docUrl);
            $this->assertSame('req_123', $e->requestId);
            $this->assertFalse($e->outcomeUnknown);
        }
    }

    public function test_a_write_is_sent_once_and_a_5xx_marks_the_outcome_unknown(): void
    {
        Http::fake(['*/checkout-sessions' => Http::response(['detail' => 'Upstream error', 'error_code' => 'INTERNAL_ERROR'], 503)]);

        try {
            Bachs::createCheckoutSession(['pricing' => ['currency' => 'USD', 'amount' => '1.00']]);
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame(503, $e->statusCode);
            $this->assertTrue($e->outcomeUnknown);
        }

        Http::assertSentCount(1);
    }

    public function test_a_read_is_retried_after_a_retryable_status(): void
    {
        Http::fake(['*/subscriptions/sub_1' => Http::sequence()
            ->push(['detail' => 'busy'], 503)
            ->push(['detail' => 'slow down'], 429, ['Retry-After' => '2'])
            ->push(['id' => 'sub_1'], 200),
        ]);

        $subscription = Bachs::getSubscription('sub_1');

        $this->assertSame('sub_1', $subscription['id']);
        Http::assertSentCount(3);
        Sleep::assertSleptTimes(2);
        Sleep::assertSequence([
            Sleep::for(500)->milliseconds(),
            Sleep::for(2000)->milliseconds(),
        ]);
    }

    public function test_a_read_gives_up_after_the_retry_budget(): void
    {
        Http::fake(['*/subscriptions' => Http::response(['detail' => 'down'], 500)]);

        $this->expectException(ApiException::class);

        try {
            Bachs::listSubscriptions();
        } finally {
            Http::assertSentCount(3); // 1 attempt + 2 retries
        }
    }

    public function test_a_read_does_not_retry_a_4xx(): void
    {
        Http::fake(['*/subscriptions/sub_missing' => Http::response(['detail' => 'Not found', 'error_code' => 'NOT_FOUND'], 404)]);

        try {
            Bachs::getSubscription('sub_missing');
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame('NOT_FOUND', $e->errorCode);
        }

        Http::assertSentCount(1);
    }

    public function test_the_retry_budget_can_be_overridden_per_call(): void
    {
        Http::fake(['*/subscriptions' => Http::response(['detail' => 'down'], 500)]);

        try {
            Bachs::withMaxRetries(0)->listSubscriptions();
        } catch (ApiException) {
        }

        Http::assertSentCount(1);
    }

    public function test_a_connection_failure_throws_a_network_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Could not connect'));

        try {
            Bachs::createProduct(['name' => 'Pro']);
            $this->fail('Expected a NetworkException.');
        } catch (NetworkException $e) {
            $this->assertNotInstanceOf(TimeoutException::class, $e);
            $this->assertTrue($e->outcomeUnknown);
        }
    }

    public function test_a_timeout_throws_a_timeout_exception_after_retrying_a_read(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: Operation timed out after 30000 milliseconds');
        });

        try {
            Bachs::getSubscription('sub_1');
            $this->fail('Expected a TimeoutException.');
        } catch (TimeoutException $e) {
            $this->assertFalse($e->outcomeUnknown);
        }

        $this->assertSame(3, $calls);
    }

    public function test_it_sends_the_idempotency_key_on_writes(): void
    {
        Http::fake(['*/checkout-sessions' => Http::response(['checkout_url' => 'https://checkout.bachs.io/x'])]);

        Bachs::withIdempotencyKey('checkout-order-123')->createCheckoutSession([
            'pricing' => ['currency' => 'USD', 'amount' => '1.00'],
        ]);

        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', 'checkout-order-123'));
    }

    public function test_the_idempotency_key_does_not_leak_into_the_shared_client(): void
    {
        Http::fake(['*' => Http::response(['id' => 'x'])]);

        Bachs::withIdempotencyKey('once')->createProduct(['name' => 'Pro']);
        Bachs::createProduct(['name' => 'Pro']);

        $recorded = Http::recorded();
        $this->assertTrue($recorded[0][0]->hasHeader('Idempotency-Key'));
        $this->assertFalse($recorded[1][0]->hasHeader('Idempotency-Key'));
    }

    public function test_the_idempotency_key_is_not_sent_on_reads_or_deletes(): void
    {
        Http::fake(['*' => Http::response(['id' => 'sub_1'])]);

        $client = Bachs::withIdempotencyKey('k');
        $client->getSubscription('sub_1');
        $client->cancelSubscriptionImmediately('sub_1');

        Http::assertNotSent(fn (Request $request) => $request->hasHeader('Idempotency-Key'));
    }

    public function test_an_empty_success_body_returns_an_empty_array(): void
    {
        Http::fake(['*' => Http::response('', 204)]);

        $this->assertSame([], Bachs::cancelSubscriptionImmediately('sub_1'));
    }

    public function test_checkout_urls_fall_back_to_the_configured_defaults(): void
    {
        config(['bachs.success_url' => 'https://example.com/thanks', 'bachs.cancel_url' => 'https://example.com/cart']);
        Http::fake(['*' => Http::response(['checkout_url' => 'x'])]);

        Bachs::createCheckoutSession(['pricing' => ['currency' => 'USD', 'amount' => '1.00']]);
        Bachs::createCheckoutSession([
            'pricing' => ['currency' => 'USD', 'amount' => '1.00'],
            'success_url' => 'https://example.com/custom',
        ]);

        $recorded = Http::recorded();
        $this->assertSame('https://example.com/thanks', $recorded[0][0]['success_url']);
        $this->assertSame('https://example.com/cart', $recorded[0][0]['cancel_url']);
        $this->assertSame('https://example.com/custom', $recorded[1][0]['success_url']);
    }
}
