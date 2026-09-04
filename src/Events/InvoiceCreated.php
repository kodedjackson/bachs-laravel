<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class InvoiceCreated
{
    use Dispatchable, SerializesModels;

    public array $invoice;

    /**
     * Create a new event instance.
     *
     * @param array $invoice The invoice object from the webhook payload.
     */
    public function __construct(array $invoice)
    {
        $this->invoice = $invoice;
    }
}
