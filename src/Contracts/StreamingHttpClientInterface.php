<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Http\HttpResponse;

/**
 * Strategy: an HTTP client that can stream.
 *
 * Gives the body piece by piece while it arrives.
 */
interface StreamingHttpClientInterface extends HttpClientInterface
{
    /**
     * Send a JSON POST and stream the body.
     *
     * $onData gets pieces of a 2xx body only:
     * an error body is returned whole instead.
     *
     * @param  string  $url  Full URL to call.
     * @param  array<string, string>  $headers  Extra request headers.
     * @param  array<string, mixed>  $body  Data sent as JSON.
     * @param  callable(string): void  $onData  Gets each body piece.
     * @return HttpResponse Status, headers and full body.
     *
     * @throws ConnectionException When no response is received.
     * @throws ApiException When the body cannot be encoded.
     */
    public function stream(string $url, array $headers, array $body, callable $onData): HttpResponse;
}
