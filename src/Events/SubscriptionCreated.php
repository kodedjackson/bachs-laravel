<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SubscriptionCreated
{
    use Dispatchable, SerializesModels;

    public array $subscription;

    /**
     * Create a new event instance.
     *
     * @param array $subscription The subscription object from the webhook payload.
     */
    public function __construct(array $subscription)
    {
        $this->subscription = $subscription;
    }
}
