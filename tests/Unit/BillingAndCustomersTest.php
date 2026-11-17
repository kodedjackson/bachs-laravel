<?php

namespace Kodedjackson\Bachs\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\LazyCollection;
use Kodedjackson\Bachs\Facades\Bachs;
use Kodedjackson\Bachs\Tests\TestCase;

class BillingAndCustomersTest extends TestCase
{
    private const BASE = 'https://sandbox-api.bachs.io/v1';

    public function test_it_gets_a_checkout_session(): void
    {
        Http::fake(['*/checkout-sessions/chk_1' => Http::response(['id' => 'chk_1', 'status' => 'complete'])]);

        $this->assertSame('complete', Bachs::getCheckoutSession('chk_1')['status']);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::BASE . '/checkout-sessions/chk_1');
    }

    public function test_it_gets_and_updates_a_product(): void
    {
        Http::fake(['*/products/prod_1' => Http::response(['id' => 'prod_1', 'name' => 'Pro'])]);

        Bachs::getProduct('prod_1');
        Bachs::updateProduct('prod_1', ['name' => 'Pro+']);

        $recorded = Http::recorded();
        $this->assertSame('GET', $recorded[0][0]->method());
        $this->assertSame('PATCH', $recorded[1][0]->method());
        $this->assertSame('Pro+', $recorded[1][0]['name']);
    }

    public function test_it_lists_products_sending_booleans_as_true_or_false(): void
    {
        Http::fake(['*/products*' => Http::response(['items' => [], 'pagination' => ['has_more' => false]])]);

        Bachs::listProducts(['include_archived' => true, 'limit' => 5]);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'include_archived=true') && str_contains($r->url(), 'limit=5'));
    }

    public function test_it_archives_and_unarchives_a_product_without_a_body(): void
    {
        Http::fake(['*' => Http::response(['id' => 'prod_1'])]);

        Bachs::archiveProduct('prod_1');
        Bachs::unarchiveProduct('prod_1');

        $recorded = Http::recorded();
        $this->assertSame(self::BASE . '/products/prod_1/archive', $recorded[0][0]->url());
        $this->assertSame(self::BASE . '/products/prod_1/unarchive', $recorded[1][0]->url());
        $this->assertSame('POST', $recorded[0][0]->method());
        $this->assertSame('', $recorded[0][0]->body());
    }

    public function test_it_creates_gets_and_updates_a_customer(): void
    {
        Http::fake([
            self::BASE . '/customers' => Http::response(['customer_id' => 'cust_1', 'email' => 'ngozi@example.com'], 201),
            self::BASE . '/customers/cust_1' => Http::response(['customer_id' => 'cust_1']),
        ]);

        $customer = Bachs::withIdempotencyKey('signup-usr_1234')->createCustomer([
            'email' => 'ngozi@example.com',
            'metadata' => ['user_id' => 'usr_1234'],
        ]);
        Bachs::getCustomer('cust_1');
        Bachs::updateCustomer('cust_1', ['name' => 'Ngozi A. Okafor']);

        $this->assertSame('cust_1', $customer['customer_id']);

        $recorded = Http::recorded();
        $this->assertSame('POST', $recorded[0][0]->method());
        $this->assertSame('usr_1234', $recorded[0][0]['metadata']['user_id']);
        $this->assertTrue($recorded[0][0]->hasHeader('Idempotency-Key', 'signup-usr_1234'));
        $this->assertSame('GET', $recorded[1][0]->method());
        $this->assertSame('PATCH', $recorded[2][0]->method());
        $this->assertSame('Ngozi A. Okafor', $recorded[2][0]['name']);
    }

    public function test_it_lists_customers_with_a_search(): void
    {
        Http::fake(['*/customers*' => Http::response(['items' => [], 'pagination' => ['has_more' => false]])]);

        Bachs::listCustomers(['search' => 'ngozi@example.com']);

        Http::assertSent(fn (Request $r) => $r['search'] === 'ngozi@example.com');
    }

    public function test_it_finds_a_customer_by_exact_email(): void
    {
        Http::fake(['*/customers*' => Http::response(['items' => [
            ['customer_id' => 'cust_a', 'email' => 'ngozi.o@example.com'],
            ['customer_id' => 'cust_b', 'email' => 'Ngozi@Example.com'],
        ], 'pagination' => ['has_more' => false, 'next_cursor' => null]])]);

        $this->assertSame('cust_b', Bachs::findCustomerByEmail('ngozi@example.com')['customer_id']);
    }

    public function test_find_customer_by_email_returns_null_when_there_is_no_exact_match(): void
    {
        Http::fake(['*/customers*' => Http::response(['items' => [
            ['customer_id' => 'cust_a', 'email' => 'ngozi.o@example.com'],
        ], 'pagination' => ['has_more' => false]])]);

        $this->assertNull(Bachs::findCustomerByEmail('ngozi@example.com'));
    }

    public function test_it_creates_a_customer_portal_session(): void
    {
        Http::fake(['*/customers/cust_1/portal-sessions' => Http::response([
            'id' => 'psn_1',
            'url' => 'https://portal.bachs.io/s/abc',
        ])]);

        $this->assertSame('https://portal.bachs.io/s/abc', Bachs::customerPortalUrl('cust_1'));

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === self::BASE . '/customers/cust_1/portal-sessions');
    }

    public function test_it_walks_every_page_lazily_with_the_cursor(): void
    {
        Http::fake(['*/customers*' => Http::sequence()
            ->push(['items' => [['customer_id' => 'cust_1'], ['customer_id' => 'cust_2']], 'pagination' => ['has_more' => true, 'next_cursor' => 'cur_2']])
            ->push(['items' => [['customer_id' => 'cust_3']], 'pagination' => ['has_more' => false, 'next_cursor' => null]]),
        ]);

        $customers = Bachs::allCustomers(['search' => 'example.com']);

        $this->assertInstanceOf(LazyCollection::class, $customers);
        Http::assertNothingSent(); // nothing is fetched until you iterate

        $this->assertSame(['cust_1', 'cust_2', 'cust_3'], $customers->pluck('customer_id')->all());

        $recorded = Http::recorded();
        $this->assertCount(2, $recorded);
        $this->assertNull($recorded[0][0]['cursor'] ?? null);
        $this->assertSame('100', (string) $recorded[0][0]['limit']);
        $this->assertSame('cur_2', $recorded[1][0]['cursor']);
        $this->assertSame('example.com', $recorded[1][0]['search']);
    }

    public function test_pagination_only_fetches_the_pages_it_needs(): void
    {
        Http::fake(['*/subscriptions*' => Http::response([
            'items' => [['id' => 'sub_1'], ['id' => 'sub_2']],
            'pagination' => ['has_more' => true, 'next_cursor' => 'cur_next'],
        ])]);

        $first = Bachs::allSubscriptions(['status' => 'active'])->first();

        $this->assertSame('sub_1', $first['id']);
        Http::assertSentCount(1);
    }

    public function test_it_walks_all_products(): void
    {
        Http::fake(['*/products*' => Http::response(['items' => [['id' => 'prod_1']], 'pagination' => ['has_more' => false]])]);

        $this->assertSame(['prod_1'], Bachs::allProducts()->pluck('id')->all());
    }

    public function test_it_updates_the_seat_count(): void
    {
        Http::fake(['*/subscriptions/sub_1' => Http::response(['id' => 'sub_1', 'seats' => 5])]);

        Bachs::updateSubscriptionSeats('sub_1', 5);

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH'
            && $r->data() === ['seats' => 5, 'proration_behavior' => 'invoice_now']);
    }

    public function test_it_updates_the_seat_count_on_a_specific_item(): void
    {
        Http::fake(['*/subscriptions/sub_1' => Http::response(['id' => 'sub_1'])]);

        Bachs::updateSubscriptionSeats('sub_1', 3, 'next_cycle', 'si_123');

        Http::assertSent(fn (Request $r) => $r['seats'] === 3
            && $r['proration_behavior'] === 'next_cycle'
            && $r['subscription_item_id'] === 'si_123');
    }

    public function test_it_refuses_fewer_than_one_seat(): void
    {
        Http::fake();

        $this->expectException(\InvalidArgumentException::class);

        try {
            Bachs::updateSubscriptionSeats('sub_1', 0);
        } finally {
            Http::assertNothingSent();
        }
    }
}
