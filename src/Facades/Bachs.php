<?php

namespace Kodedjackson\Bachs\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array createCheckoutSession(array $payload)
 * @method static array getCheckoutSession(string $checkoutId)
 * @method static array createProduct(array $payload)
 * @method static array getProduct(string $productId)
 * @method static array updateProduct(string $productId, array $payload)
 * @method static array listProducts(array $query = [])
 * @method static \Illuminate\Support\LazyCollection allProducts(array $query = [])
 * @method static array archiveProduct(string $productId)
 * @method static array unarchiveProduct(string $productId)
 * @method static array createCustomer(array $payload)
 * @method static array getCustomer(string $customerId)
 * @method static array updateCustomer(string $customerId, array $payload)
 * @method static array listCustomers(array $query = [])
 * @method static \Illuminate\Support\LazyCollection allCustomers(array $query = [])
 * @method static array|null findCustomerByEmail(string $email)
 * @method static array createCustomerPortalSession(string $customerId)
 * @method static string customerPortalUrl(string $customerId)
 * @method static array listSubscriptions(array $query = [])
 * @method static \Illuminate\Support\LazyCollection allSubscriptions(array $query = [])
 * @method static array updateSubscriptionSeats(string $subscriptionId, int $seats, string $prorationBehavior = 'invoice_now', ?string $subscriptionItemId = null)
 * @method static \Illuminate\Support\LazyCollection paginate(string $path, array $query = [])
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
 * @method static \Kodedjackson\Bachs\BachsClient withIdempotencyKey(string $key)
 * @method static \Kodedjackson\Bachs\BachsClient withTimeout(int $seconds)
 * @method static \Kodedjackson\Bachs\BachsClient withMaxRetries(int $retries)
 * @method static array request(string $method, string $path, array $data = [])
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