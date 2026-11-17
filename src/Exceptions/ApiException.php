<?php

namespace Kodedjackson\Bachs\Exceptions;

use Illuminate\Http\Client\Response;

/**
 * The Bachs API answered with a non-2xx response.
 *
 * Branch on $errorCode (stable, e.g. "VALIDATION_ERROR", "NOT_FOUND"), never
 * on the human-readable message.
 */
class ApiException extends BachsException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?string $errorCode = null,
        public readonly array $fieldErrors = [],
        public readonly ?string $docUrl = null,
        public readonly array $details = [],
        public readonly ?string $requestId = null,
        public readonly ?int $retryAfter = null,
        public readonly array $body = [],
        public readonly bool $outcomeUnknown = false,
    ) {
        parent::__construct($message, $statusCode);
    }

    /**
     * @param bool $isWrite Whether the request was a write (POST/PATCH/PUT/DELETE).
     *   A 5xx on a write leaves its outcome uncertain: it may have been applied.
     */
    public static function fromResponse(Response $response, bool $isWrite = false): self
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];

        $detail = $body['detail'] ?? null;
        $detail = is_string($detail) ? $detail : null;

        $retryAfter = $response->header('Retry-After');

        return new self(
            message: $detail ?? "Bachs API request failed with status {$response->status()}",
            statusCode: $response->status(),
            errorCode: $body['error_code'] ?? null,
            fieldErrors: is_array($body['errors'] ?? null) ? $body['errors'] : [],
            docUrl: $body['doc_url'] ?? null,
            details: is_array($body['details'] ?? null) ? $body['details'] : [],
            requestId: $response->header('X-Request-Id') ?: null,
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
            body: $body,
            outcomeUnknown: $isWrite && $response->serverError(),
        );
    }
}
