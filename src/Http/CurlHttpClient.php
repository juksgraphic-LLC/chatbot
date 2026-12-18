<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Http;

use JsonException;
use Juksgraphic\ChatBot\Contracts\StreamingHttpClientInterface;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;

/**
 * HTTP client using the PHP cURL extension.
 *
 * Default client: no extra package needed.
 * Can stream (Server-Sent Events).
 */
final class CurlHttpClient implements StreamingHttpClientInterface
{
    /**
     * Create a cURL client.
     *
     * @param  string|null  $apiKey  Sent as Bearer token, null for none.
     * @param  int  $timeout  Max seconds for one request.
     * @param  array<string, string>  $headers  Headers added to every request.
     *
     * @throws ConfigurationException When cURL is missing or values invalid.
     */
    public function __construct(
        /** Sent as Bearer token, null for none. */
        private readonly ?string $apiKey = null,
        /** Max seconds for one request. */
        private readonly int $timeout = 60,
        /** Headers added to every request. */
        private readonly array $headers = [],
    ) {
        if (! extension_loaded('curl')) {
            throw ConfigurationException::missingExtension('curl', 'CurlHttpClient');
        }

        if ($apiKey !== null && trim($apiKey) === '') {
            throw ConfigurationException::emptyValue('apiKey');
        }

        if ($timeout < 1) {
            throw ConfigurationException::outOfRange('timeout', $timeout, 1, PHP_INT_MAX);
        }
    }

    /**
     * Send a JSON POST request with cURL.
     *
     * @param  string  $url  Full URL to call.
     * @param  array<string, string>  $headers  Extra request headers.
     * @param  array<string, mixed>  $body  Data sent as JSON.
     * @return HttpResponse Response, whatever its status.
     *
     * @throws ConnectionException When no response is received.
     * @throws ApiException When the body cannot be encoded.
     */
    public function post(string $url, array $headers, array $body): HttpResponse
    {
        return $this->send($url, $headers, $body, null);
    }

    /**
     * Send a JSON POST and stream a 2xx body.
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
    public function stream(string $url, array $headers, array $body, callable $onData): HttpResponse
    {
        return $this->send($url, $headers, $body, $onData);
    }

    /**
     * Run one cURL request.
     *
     * @param  string  $url  Full URL to call.
     * @param  array<string, string>  $headers  Extra request headers.
     * @param  array<string, mixed>  $body  Data sent as JSON.
     * @param  (callable(string): void)|null  $onData  Gets body pieces, null to wait.
     * @return HttpResponse
     *
     * @throws ConnectionException When no response is received.
     * @throws ApiException When the body cannot be encoded.
     */
    private function send(string $url, array $headers, array $body, ?callable $onData): HttpResponse
    {
        $json = $this->encode($body);
        $responseHeaders = [];
        $responseBody = '';

        $curl = curl_init($url);

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => $this->buildHeaders($headers),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            // Collect each header line
            CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);

                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
            // Keep the body; stream only 2xx bodies
            CURLOPT_WRITEFUNCTION => function ($curl, string $piece) use (&$responseBody, $onData): int {
                $responseBody .= $piece;
                $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

                if ($onData !== null && $status >= 200 && $status < 300) {
                    $onData($piece);
                }

                return strlen($piece);
            },
        ]);

        if (curl_exec($curl) === false) {
            throw ConnectionException::failed($url, curl_error($curl));
        }

        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        return new HttpResponse($status, $responseBody, $responseHeaders);
    }

    /**
     * Merge default, auth and request headers.
     *
     * @param  array<string, string>  $headers  Request headers.
     * @return list<string> Lines like "Name: value".
     */
    private function buildHeaders(array $headers): array
    {
        $all = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];

        if ($this->apiKey !== null) {
            $all['Authorization'] = 'Bearer '.$this->apiKey;
        }

        $all = [...$all, ...$this->headers, ...$headers];

        $lines = [];

        foreach ($all as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        return $lines;
    }

    /**
     * Encode the body as JSON.
     *
     * @param  array<string, mixed>  $body  Data to encode.
     * @return string
     *
     * @throws ApiException When encoding fails.
     */
    private function encode(array $body): string
    {
        try {
            return json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $error) {
            throw ApiException::invalidRequestBody($error->getMessage());
        }
    }
}
