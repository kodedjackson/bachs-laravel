<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired for every verified webhook delivery, whatever its type, before the
 * type-specific event (if the package has one). Use it to handle event types
 * the package doesn't map yet, or to log every delivery.
 */
class WebhookReceived
{
    use Dispatchable;

    /**
     * @param string  $type    The event type, e.g. "refund.paid".
     * @param array   $data    The payload's "data" object.
     * @param array   $payload The full decoded payload (id, type, created_at, data, ...).
     * @param ?string $id      The event id (evt_...), when present.
     */
    public function __construct(
        public string $type,
        public array $data,
        public array $payload,
        public ?string $id = null,
    ) {
    }
}
