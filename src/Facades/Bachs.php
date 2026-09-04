<?php

namespace Kodedjackson\Bachs\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array createCheckoutSession(array $payload)
 * @method static array createProduct(array $payload)
 * @method static array listSubscriptions(array $query = [])
 * @method static array getSubscription(string $subscriptionId)
 * @method static array updateSubscription(string $subscriptionId, array $payload)
 * @method static array cancelSubscription(string $subscriptionId, array $payload = [])
 * @method static array changeSubscriptionPlan(string $subscriptionId, string $productId, string $prorationBehavior = 'invoice_now')
 * @method static array extendSubscriptionTrial(string $subscriptionId, string|\DateTimeInterface $trialEnd)
 * @method static array endSubscriptionTrial(string $subscriptionId)
 * @method static array updateSubscriptionPaymentMethod(string $subscriptionId, string $paymentMethodId)
 * @method static array updateSubscriptionMetadata(string $subscriptionId, array $metadata)
 * @method static array cancelSubscriptionAtPeriodEnd(string $subscriptionId, ?string $reason = null)
 * @method static array cancelSubscriptionImmediately(string $subscriptionId, ?string $reason = null)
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