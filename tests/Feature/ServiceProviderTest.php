<?php

namespace Kodedjackson\Bachs\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Kodedjackson\Bachs\BachsClient;
use Kodedjackson\Bachs\Facades\Bachs;
use Kodedjackson\Bachs\Tests\TestCase;

class ServiceProviderTest extends TestCase
{
    public function test_it_merges_the_package_config(): void
    {
        $this->assertSame('sk_sandbox_test', config('bachs.secret_key'));
        $this->assertSame(300, config('bachs.webhook_tolerance'));
    }

    public function test_it_binds_the_bachs_singleton(): void
    {
        $this->assertInstanceOf(BachsClient::class, $this->app->make('bachs'));
        $this->assertSame($this->app->make('bachs'), $this->app->make('bachs'));
    }

    public function test_the_facade_resolves_to_the_client(): void
    {
        $this->assertInstanceOf(BachsClient::class, Bachs::getFacadeRoot());
    }

    public function test_it_registers_the_webhook_route(): void
    {
        $route = Route::getRoutes()->getByName('bachs.webhook');

        $this->assertNotNull($route);
        $this->assertSame(['POST'], $route->methods());
        $this->assertSame('bachs/webhook', $route->uri());
    }
}
