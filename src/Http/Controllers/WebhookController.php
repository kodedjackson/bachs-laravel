<?php

namespace Kodedjackson\Bachs\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Kodedjackson\Bachs\Events\CollectionSucceeded;

class WebhookController extends Controller
{
    /**
     * Handle incoming webhooks from Bachs.
     */
    public function handle(Request $request)
    {
        $signature = $request->header('Bachs-Signature');
        $secret = config('bachs.webhook_secret');

        if (! $signature || ! $secret) {
            return response()->json(['error' => 'Missing signature or secret'], 400);
        }

        // Verify the signature using the raw, unparsed request body
        $computedSignature = hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($computedSignature, $signature)) {
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payload = $request->all();

        // Dispatch specific events based on the webhook type
        if (($payload['type'] ?? '') === 'collection.succeeded') {
            event(new CollectionSucceeded($payload['data']));
        }

        // Always return 200 OK to acknowledge receipt
        return response()->json(['status' => 'Webhook received successfully'], 200);
    }
}