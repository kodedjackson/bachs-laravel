<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;

class CustomerCreated
{
    use Dispatchable;

    public array $customer;

    /**
     * Fired for the `customer.created` webhook: a new customer is created, through the API or by a checkout.
     *
     * @param array $customer The customer object from the webhook payload.
     */
    public function __construct(array $customer)
    {
        $this->customer = $customer;
    }
}
