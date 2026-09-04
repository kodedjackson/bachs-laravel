<?php

namespace Kodedjackson\Bachs\Tests;

use Kodedjackson\Bachs\BachsServiceProvider;
use Kodedjackson\Bachs\Facades\Bachs;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * The webhook signing secret used across the test suite.
     */
    public const WEBHOOK_SECRET = 'whsec_test_secret';

    protected function getPackageProviders($app): array
    {
        return [
            BachsServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Bachs' => Bachs::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('bachs.public_key', 'pk_sandbox_test');
        $app['config']->set('bachs.secret_key', 'sk_sandbox_test');
        $app['config']->set('bachs.base_url', 'https://sandbox-api.bachs.io/v1');
        $app['config']->set('bachs.currency', 'USD');
        $app['config']->set('bachs.webhook_secret', self::WEBHOOK_SECRET);
        $app['config']->set('bachs.webhook_tolerance', 300);
    }

    /**
     * Sign a webhook payload the way Bachs does and POST it to the package's
     * webhook endpoint: X-Bachs-Signature = HMAC-SHA256("{timestamp}.{body}").
     */
    protected function postWebhook(array $payload, ?int $timestamp = null, ?string $signatureOverride = null)
    {
        $timestamp ??= time();
        $body = json_encode($payload);
        $signature = $signatureOverride ?? hash_hmac('sha256', "{$timestamp}.{$body}", self::WEBHOOK_SECRET);

        return $this->call('POST', '/bachs/webhook', [], [], [], [
            'HTTP_X_BACHS_SIGNATURE' => $signature,
            'HTTP_X_BACHS_TIMESTAMP' => (string) $timestamp,
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }
}
