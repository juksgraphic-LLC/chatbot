<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Http\HttpResponse;

/**
 * Strategy: how an HTTP request is sent.
 *
 * A client only moves bytes. It never reads
 * the API format and never throws on 4xx/5xx.
 */
interface HttpClientInterface
{
    /**
     * Send a JSON POST request.
     *
     * @param  string  $url  Full URL to call.
     * @param  array<string, string>  $headers  Extra request headers.
     * @param  array<string, mixed>  $body  Data sent as JSON.
     * @return HttpResponse Response, whatever its status.
     *
     * @throws ConnectionException When no response is received.
     * @throws ApiException When the body cannot be encoded.
     */
    public function post(string $url, array $headers, array $body): HttpResponse;
}
