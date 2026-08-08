<?php

namespace Kodedjackson\Bachs\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array createCheckoutSession(array $payload)
 * @method static array createProduct(array $payload)
 *
 * @see \Kodedjackson\Bachs\BachsClient
 */
class Bachs extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'bachs';
    }
}