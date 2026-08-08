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
}