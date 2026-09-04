<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SubscriptionCanceled
{
    use Dispatchable, SerializesModels;

    public array $subscription;

    /**
     * Create a new event instance.
     *
     * Fired when a subscription reaches the terminal "canceled" status,
     * whether by immediate cancellation, a scheduled cancellation reaching
     * current_period_end, or exhausted payment recovery.
     *
     * @param array $subscription The subscription object from the webhook payload.
     */
    public function __construct(array $subscription)
    {
        $this->subscription = $subscription;
    }
}
