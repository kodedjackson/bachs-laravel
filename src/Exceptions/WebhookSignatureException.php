<?php

namespace Kodedjackson\Bachs\Exceptions;

/**
 * A webhook delivery failed signature verification.
 */
class WebhookSignatureException extends BachsException
{
    public const MISSING = 'missing';
    public const STALE = 'stale';
    public const INVALID = 'invalid';

    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}
