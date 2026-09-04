<?php

namespace Kodedjackson\Bachs\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class InvoicePaymentFailed
{
    use Dispatchable, SerializesModels;

    public array $invoice;

    /**
     * Create a new event instance.
     *
     * Fired every time a renewal or recovery-retry charge fails. The
     * subscription moves to "past_due" (or "unpaid"/"canceled" once
     * recovery is exhausted) — see the Bachs payment recovery docs.
     *
     * @param array $invoice The invoice object from the webhook payload.
     */
    public function __construct(array $invoice)
    {
        $this->invoice = $invoice;
    }
}
