<?php

namespace Kodedjackson\Bachs\Exceptions;

use Throwable;

/**
 * The request never got a response: DNS, connection, or TLS failure.
 *
 * When $outcomeUnknown is true (a write), the request may still have reached
 * Bachs. Look the operation up before retrying, and retry with the same
 * idempotency key.
 */
class NetworkException extends BachsException
{
    public function __construct(
        string $message,
        public readonly bool $outcomeUnknown = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
