<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;

class CustomerUpdated
{
    use Dispatchable;

    public array $customer;

    /**
     * Fired for the `customer.updated` webhook: a customer's details change.
     *
     * @param array $customer The customer object from the webhook payload.
     */
    public function __construct(array $customer)
    {
        $this->customer = $customer;
    }
}
