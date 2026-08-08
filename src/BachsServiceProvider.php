<?php

namespace Kodedjackson\Bachs;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class BachsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Merge package configuration with app configuration
        $this->mergeConfigFrom(__DIR__ . '/../config/bachs.php', 'bachs');

        // Bind singleton into the container
        $this->app->singleton('bachs', function ($app) {
            return new BachsClient(
                config('bachs.secret_key'),
                config('bachs.base_url')
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/bachs.php' => config_path('bachs.php'),
            ], 'bachs-config');
        }

        // Register package routes
        Route::post('bachs/webhook', [\Kodedjackson\Bachs\Http\Controllers\WebhookController::class, 'handle'])
            ->name('bachs.webhook');
    }
}