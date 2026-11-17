<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;

class CheckoutExpired
{
    use Dispatchable;

    public array $checkout;

    /**
     * Fired for the `checkout.expired` webhook: an open checkout session lapses without the customer completing it.
     *
     * @param array $checkout The checkout object from the webhook payload.
     */
    public function __construct(array $checkout)
    {
        $this->checkout = $checkout;
    }
}
