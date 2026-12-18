<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Exceptions;

/**
 * Thrown when the API returns an error.
 */
class ApiException extends ChatBotException
{
    /**
     * Create an API error.
     *
     * @param  string  $message  Readable error message.
     * @param  int  $statusCode  HTTP status, 0 when unknown.
     * @param  string  $responseBody  Raw body sent by the API.
     */
    public function __construct(
        string $message,
        /** HTTP status, 0 when unknown. */
        public readonly int $statusCode = 0,
        /** Raw body sent by the API. */
        public readonly string $responseBody = '',
    ) {
        parent::__construct($message, $statusCode);
    }

    /**
     * Create the right error for a status.
     *
     * @param  int  $status  HTTP status code.
     * @param  string  $body  Raw response body.
     * @param  int|null  $retryAfter  Seconds to wait, from headers.
     * @return self Authentication, rate limit or generic error.
     */
    public static function fromStatus(int $status, string $body, ?int $retryAfter = null): self
    {
        $message = "API request failed with status {$status}: ".self::readMessage($body);

        return match ($status) {
            401, 403 => new AuthenticationException($message, $status, $body),
            429 => new RateLimitException($message, $status, $body, $retryAfter),
            default => new self($message, $status, $body),
        };
    }

    /**
     * Create an error for an unreadable response.
     *
     * @param  string  $reason  What is wrong.
     * @param  int  $status  HTTP status code.
     * @param  string  $body  Raw response body.
     * @return self
     */
    public static function invalidResponse(string $reason, int $status = 0, string $body = ''): self
    {
        return new self("The API response is invalid: {$reason}.", $status, $body);
    }

    /**
     * Create an error for a body that cannot be encoded.
     *
     * @param  string  $reason  Encoding error.
     * @return self
     */
    public static function invalidRequestBody(string $reason): self
    {
        return new self("The request body cannot be encoded as JSON: {$reason}.");
    }

    /**
     * Find the error text inside the body.
     *
     * @param  string  $body  Raw response body.
     * @return string API message or a short body extract.
     */
    private static function readMessage(string $body): string
    {
        $data = json_decode($body, true);

        // OpenAI uses error.message, Cerebras uses message
        $message = $data['error']['message'] ?? $data['message'] ?? null;

        if (is_string($message) && $message !== '') {
            return $message;
        }

        return trim($body) === '' ? 'empty response' : mb_substr(trim($body), 0, 200);
    }
}
