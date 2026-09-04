<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SubscriptionUpdated
{
    use Dispatchable, SerializesModels;

    public array $subscription;

    /**
     * Create a new event instance.
     *
     * Fired for any change to a subscription: a plan change, a trial being
     * added/extended/ended, a payment method swap, a metadata update, or a
     * scheduled cancellation (cancel_at_period_end).
     *
     * @param array $subscription The subscription object from the webhook payload.
     */
    public function __construct(array $subscription)
    {
        $this->subscription = $subscription;
    }
}
