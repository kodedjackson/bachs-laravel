<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CollectionSucceeded
{
    use Dispatchable, SerializesModels;

    public array $paymentData;

    /**
     * Create a new event instance.
     *
     * @param array $paymentData The inner 'data' object from the webhook payload.
     */
    public function __construct(array $paymentData)
    {
        $this->paymentData = $paymentData;
    }
}