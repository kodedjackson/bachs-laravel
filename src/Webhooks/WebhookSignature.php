<?php

namespace Kodedjackson\Bachs\Webhooks;

use Kodedjackson\Bachs\Exceptions\WebhookSignatureException;

/**
 * Verifies Bachs webhook signatures.
 *
 * Prefers X-Bachs-Signature-V2 ("t={timestamp},v1={sig},v1={sig}..."), which
 * carries one v1 signature per currently valid secret, so deliveries keep
 * verifying during a secret rotation. Falls back to the original
 * X-Bachs-Timestamp + X-Bachs-Signature pair.
 *
 * Both sign HMAC-SHA256("{timestamp}.{raw_body}") with the endpoint secret.
 */
class WebhookSignature
{
    /**
     * @param array<string, string|null> $headers Header values keyed by lower-case name.
     *
     * @throws WebhookSignatureException
     */
    public static function verify(string $payload, array $headers, string $secret, int $tolerance = 300): void
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        [$timestamp, $signatures] = self::extract($headers);

        if ($timestamp === null || $signatures === [] || $secret === '') {
            throw new WebhookSignatureException('Missing signature, timestamp, or secret', WebhookSignatureException::MISSING);
        }

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > $tolerance) {
            throw new WebhookSignatureException('Timestamp outside tolerance', WebhookSignatureException::STALE);
        }

        $expected = self::compute($timestamp, $payload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new WebhookSignatureException('Invalid signature', WebhookSignatureException::INVALID);
    }

    /**
     * Compute the hex signature for a timestamp and raw body.
     */
    public static function compute(string|int $timestamp, string $payload, string $secret): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
    }

    /**
     * Build the headers Bachs would send for a payload. Handy for testing
     * your own webhook listeners.
     *
     * @return array<string, string>
     */
    public static function headers(string $payload, string $secret, ?int $timestamp = null): array
    {
        $timestamp ??= time();
        $signature = self::compute($timestamp, $payload, $secret);

        return [
            'X-Bachs-Timestamp' => (string) $timestamp,
            'X-Bachs-Signature' => $signature,
            'X-Bachs-Signature-V2' => "t={$timestamp},v1={$signature}",
        ];
    }

    /**
     * @return array{0: ?string, 1: list<string>}
     */
    protected static function extract(array $headers): array
    {
        $v2 = $headers['x-bachs-signature-v2'] ?? null;

        if (is_string($v2) && $v2 !== '') {
            $timestamp = null;
            $signatures = [];

            foreach (explode(',', $v2) as $part) {
                [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

                if ($key === 't') {
                    $timestamp = $value;
                } elseif ($key === 'v1' && $value !== '') {
                    $signatures[] = $value;
                }
            }

            return [$timestamp, $signatures];
        }

        $timestamp = $headers['x-bachs-timestamp'] ?? null;
        $signature = $headers['x-bachs-signature'] ?? null;

        return [
            is_string($timestamp) && $timestamp !== '' ? $timestamp : null,
            is_string($signature) && $signature !== '' ? [$signature] : [],
        ];
    }
}
