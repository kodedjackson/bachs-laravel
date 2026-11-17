<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;

class CheckoutCompleted
{
    use Dispatchable;

    public array $checkout;

    /**
     * Fired for the `checkout.completed` webhook: a customer finishes a checkout session, whether or not a payment was collected. Check $checkout['payment_status'] to see if money was taken.
     *
     * @param array $checkout The checkout object from the webhook payload.
     */
    public function __construct(array $checkout)
    {
        $this->checkout = $checkout;
    }
}
