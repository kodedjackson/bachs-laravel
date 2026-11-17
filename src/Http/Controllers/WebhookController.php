<?php

namespace Kodedjackson\Bachs\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Kodedjackson\Bachs\Events\CheckoutCompleted;
use Kodedjackson\Bachs\Events\CheckoutExpired;
use Kodedjackson\Bachs\Events\CollectionSucceeded;
use Kodedjackson\Bachs\Events\CustomerCreated;
use Kodedjackson\Bachs\Events\CustomerUpdated;
use Kodedjackson\Bachs\Events\InvoiceCreated;
use Kodedjackson\Bachs\Events\InvoicePaid;
use Kodedjackson\Bachs\Events\InvoicePaymentFailed;
use Kodedjackson\Bachs\Events\SubscriptionCanceled;
use Kodedjackson\Bachs\Events\SubscriptionCreated;
use Kodedjackson\Bachs\Events\SubscriptionUpdated;
use Kodedjackson\Bachs\Events\WebhookReceived;
use Kodedjackson\Bachs\Exceptions\WebhookSignatureException;
use Kodedjackson\Bachs\Webhooks\WebhookSignature;
use Throwable;

class WebhookController extends Controller
{
    /**
     * Webhook types mapped to their dedicated event classes.
     */
    protected const EVENTS = [
        'checkout.completed' => CheckoutCompleted::class,
        'checkout.expired' => CheckoutExpired::class,
        'customer.created' => CustomerCreated::class,
        'customer.updated' => CustomerUpdated::class,
        'collection.succeeded' => CollectionSucceeded::class,
        'customer.subscription.created' => SubscriptionCreated::class,
        'customer.subscription.updated' => SubscriptionUpdated::class,
        'customer.subscription.deleted' => SubscriptionCanceled::class,
        'invoice.created' => InvoiceCreated::class,
        'invoice.paid' => InvoicePaid::class,
        'invoice.payment_failed' => InvoicePaymentFailed::class,
    ];

    /**
     * Handle incoming webhooks from Bachs.
     *
     * Responses follow Bachs' retry rules: 400/401 refuse a delivery (no
     * retry), 5xx asks Bachs to retry, 2xx acknowledges it.
     */
    public function handle(Request $request)
    {
        // The raw, unparsed body must be used: re-serializing parsed JSON can
        // alter whitespace/byte order and break verification.
        $rawBody = $request->getContent();

        try {
            WebhookSignature::verify(
                $rawBody,
                [
                    'x-bachs-signature-v2' => $request->header('X-Bachs-Signature-V2'),
                    'x-bachs-signature' => $request->header('X-Bachs-Signature'),
                    'x-bachs-timestamp' => $request->header('X-Bachs-Timestamp'),
                ],
                (string) config('bachs.webhook_secret'),
                (int) config('bachs.webhook_tolerance', 300),
            );
        } catch (WebhookSignatureException $e) {
            $status = $e->reason === WebhookSignatureException::INVALID ? 401 : 400;

            return response()->json(['error' => $e->getMessage()], $status);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid JSON payload'], 400);
        }

        $type = (string) ($payload['type'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $eventId = isset($payload['id']) && is_string($payload['id']) ? $payload['id'] : null;

        if ($eventId !== null && $this->alreadyProcessed($eventId)) {
            return response()->json(['status' => 'Webhook already processed'], 200);
        }

        try {
            event(new WebhookReceived($type, $data, $payload, $eventId));

            if ($eventClass = self::EVENTS[$type] ?? null) {
                event(new $eventClass($data));
            }
        } catch (Throwable $e) {
            // A listener failed: report it and answer 5xx so Bachs retries.
            report($e);

            return response()->json(['error' => 'Webhook handler failed'], 500);
        }

        if ($eventId !== null) {
            $this->markProcessed($eventId);
        }

        return response()->json(['status' => 'Webhook received successfully'], 200);
    }

    protected function alreadyProcessed(string $eventId): bool
    {
        return config('bachs.webhook_dedupe', true)
            && $this->cache()->has($this->cacheKey($eventId));
    }

    protected function markProcessed(string $eventId): void
    {
        if (config('bachs.webhook_dedupe', true)) {
            $this->cache()->put($this->cacheKey($eventId), true, (int) config('bachs.webhook_dedupe_ttl', 86400));
        }
    }

    protected function cache()
    {
        return Cache::store(config('bachs.webhook_dedupe_store'));
    }

    protected function cacheKey(string $eventId): string
    {
        return "bachs:webhook:{$eventId}";
    }
}
