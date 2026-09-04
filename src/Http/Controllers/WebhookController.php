<?php

namespace Kodedjackson\Bachs\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Kodedjackson\Bachs\Events\CollectionSucceeded;
use Kodedjackson\Bachs\Events\InvoiceCreated;
use Kodedjackson\Bachs\Events\InvoicePaid;
use Kodedjackson\Bachs\Events\InvoicePaymentFailed;
use Kodedjackson\Bachs\Events\SubscriptionCanceled;
use Kodedjackson\Bachs\Events\SubscriptionCreated;
use Kodedjackson\Bachs\Events\SubscriptionUpdated;

class WebhookController extends Controller
{
    /**
     * Handle incoming webhooks from Bachs.
     */
    public function handle(Request $request)
    {
        $signature = $request->header('X-Bachs-Signature');
        $timestamp = $request->header('X-Bachs-Timestamp');
        $secret = config('bachs.webhook_secret');

        if (! $signature || ! $timestamp || ! $secret) {
            return response()->json(['error' => 'Missing signature, timestamp, or secret'], 400);
        }

        // Reject stale deliveries (protects against replay attacks)
        $tolerance = (int) config('bachs.webhook_tolerance', 300);

        if (abs(time() - (int) $timestamp) > $tolerance) {
            return response()->json(['error' => 'Timestamp outside tolerance'], 400);
        }

        // Verify the signature using "{timestamp}.{raw_body}", per Bachs' spec.
        // The raw, unparsed request body must be used — reading $request->all()
        // first and re-serializing it can alter whitespace/byte order and break
        // verification.
        $signedPayload = $timestamp . '.' . $request->getContent();
        $computedSignature = hash_hmac('sha256', $signedPayload, $secret);

        if (! hash_equals($computedSignature, $signature)) {
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payload = $request->all();
        $type = $payload['type'] ?? '';
        $data = $payload['data'] ?? [];

        // Dispatch a native Laravel event for each webhook type we recognize.
        match ($type) {
            'collection.succeeded' => event(new CollectionSucceeded($data)),
            'customer.subscription.created' => event(new SubscriptionCreated($data)),
            'customer.subscription.updated' => event(new SubscriptionUpdated($data)),
            'customer.subscription.deleted' => event(new SubscriptionCanceled($data)),
            'invoice.created' => event(new InvoiceCreated($data)),
            'invoice.paid' => event(new InvoicePaid($data)),
            'invoice.payment_failed' => event(new InvoicePaymentFailed($data)),
            default => null,
        };

        // Always return 200 OK to acknowledge receipt
        return response()->json(['status' => 'Webhook received successfully'], 200);
    }
}
