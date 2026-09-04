<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class InvoicePaid
{
    use Dispatchable, SerializesModels;

    public array $invoice;

    /**
     * Create a new event instance.
     *
     * Fired when a subscription invoice is paid: the first charge after a
     * trial, a normal renewal, or a successful payment-recovery retry.
     *
     * @param array $invoice The invoice object from the webhook payload.
     */
    public function __construct(array $invoice)
    {
        $this->invoice = $invoice;
    }
}
