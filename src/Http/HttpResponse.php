<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Http;

use Juksgraphic\ChatBot\Exceptions\ApiException;

/**
 * Raw HTTP response returned by any client.
 */
final readonly class HttpResponse
{
    /** @var array<string, string> Headers with lowercase names. */
    public array $headers;

    /**
     * Create a response.
     *
     * @param  int  $status  HTTP status code.
     * @param  string  $body  Raw response body.
     * @param  array<string, string>  $headers  Response headers.
     */
    public function __construct(
        /** HTTP status code. */
        public int $status,
        /** Raw response body. */
        public string $body = '',
        array $headers = [],
    ) {
        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    /**
     * Tell if the status is 2xx.
     *
     * @return bool
     */
    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * Read one header, case insensitive.
     *
     * @param  string  $name  Header name.
     * @return string|null Value, or null when missing.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Decode the body as a JSON object.
     *
     * @return array<string, mixed>
     *
     * @throws ApiException When the body is not a JSON object.
     */
    public function json(): array
    {
        $data = json_decode($this->body, true);

        if (! is_array($data)) {
            throw ApiException::invalidResponse('body is not a JSON object', $this->status, $this->body);
        }

        return $data;
    }
}
