<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Exceptions;

/**
 * Thrown when too many requests were sent (429).
 */
final class RateLimitException extends ApiException
{
    /**
     * Create a rate limit error.
     *
     * @param  string  $message  Readable error message.
     * @param  int  $statusCode  HTTP status, usually 429.
     * @param  string  $responseBody  Raw body sent by the API.
     * @param  int|null  $retryAfter  Seconds to wait before retrying.
     */
    public function __construct(
        string $message,
        int $statusCode = 429,
        string $responseBody = '',
        /** Seconds to wait before retrying. */
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $statusCode, $responseBody);
    }
}
