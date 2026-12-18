<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Http;

use Closure;
use Juksgraphic\ChatBot\Contracts\HttpClientInterface;
use Juksgraphic\ChatBot\Contracts\StreamingHttpClientInterface;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Wraps a client and retries failed requests.
 *
 * Retries network errors and statuses 408, 429, 5xx.
 * Waits longer each time, or what Retry-After says.
 * Works for chat and embeddings alike, and for
 * streams: only errors before any text are retried.
 */
final readonly class RetryingHttpClient implements StreamingHttpClientInterface
{
    /** Statuses worth trying again. */
    public const array RETRY_STATUSES = [408, 429, 500, 502, 503, 504];

    /** Waits between tries, in seconds. */
    private Closure $sleep;

    /**
     * Create a retrying client.
     *
     * @param  HttpClientInterface  $client  Client that really sends.
     * @param  int  $retries  Extra tries after the first (0 to 10).
     * @param  float  $delay  First wait in seconds, doubled each time.
     * @param  float  $maxDelay  Longest wait; a longer Retry-After is not waited.
     * @param  LoggerInterface  $logger  Gets a warning for each retry.
     * @param  (Closure(float): void)|null  $sleep  Custom wait, for tests.
     *
     * @throws ConfigurationException When a setting is out of range.
     */
    public function __construct(
        /** Client that really sends. */
        private HttpClientInterface $client,
        /** Extra tries after the first. */
        public int $retries = 2,
        /** First wait in seconds. */
        public float $delay = 0.5,
        /** Longest wait in seconds. */
        public float $maxDelay = 30.0,
        /** Gets a warning for each retry. */
        private LoggerInterface $logger = new NullLogger,
        ?Closure $sleep = null,
    ) {
        if ($retries < 0 || $retries > 10) {
            throw ConfigurationException::outOfRange('retries', $retries, 0, 10);
        }

        if ($delay < 0 || $maxDelay < $delay) {
            throw ConfigurationException::outOfRange('delay', $delay, 0, $maxDelay);
        }

        $this->sleep = $sleep ?? static fn (float $seconds) => usleep((int) round($seconds * 1_000_000));
    }

    /**
     * Send, and try again on temporary errors.
     *
     * @param  string  $url  Full URL to call.
     * @param  array<string, string>  $headers  Extra request headers.
     * @param  array<string, mixed>  $body  Data sent as JSON.
     * @return HttpResponse Last response, whatever its status.
     *
     * @throws ConnectionException When the last try gets no response.
     * @throws ApiException When the body cannot be encoded.
     */
    public function post(string $url, array $headers, array $body): HttpResponse
    {
        return $this->send(fn () => $this->client->post($url, $headers, $body), $url);
    }

    /**
     * Stream, and try again on temporary errors.
     *
     * Error bodies are never streamed, so a retry
     * never repeats text already given.
     *
     * @param  string  $url  Full URL to call.
     * @param  array<string, string>  $headers  Extra request headers.
     * @param  array<string, mixed>  $body  Data sent as JSON.
     * @param  callable(string): void  $onData  Gets each body piece.
     * @return HttpResponse
     *
     * @throws ConfigurationException When the inner client cannot stream.
     * @throws ConnectionException When the last try gets no response.
     * @throws ApiException When the body cannot be encoded.
     */
    public function stream(string $url, array $headers, array $body, callable $onData): HttpResponse
    {
        $client = $this->client;

        if (! $client instanceof StreamingHttpClientInterface) {
            throw ConfigurationException::invalidData('client', 'a StreamingHttpClientInterface to stream');
        }

        return $this->send(fn () => $client->stream($url, $headers, $body, $onData), $url);
    }

    /**
     * Run a request until it works or tries run out.
     *
     * @param  callable(): HttpResponse  $request  Sends one try.
     * @param  string  $url  Called URL, for the log.
     * @return HttpResponse
     *
     * @throws ConnectionException When the last try gets no response.
     */
    private function send(callable $request, string $url): HttpResponse
    {
        for ($try = 0; ; $try++) {
            try {
                $response = $request();
            } catch (ConnectionException $error) {
                if ($try >= $this->retries) {
                    throw $error;
                }

                $this->wait($try, $this->backoff($try), $url, $error->getMessage());

                continue;
            }

            $wait = $this->waitFor($response, $try);

            if ($wait === null) {
                return $response;
            }

            $this->wait($try, $wait, $url, "status {$response->status}");
        }
    }

    /**
     * Decide the wait before retrying a response.
     *
     * @param  HttpResponse  $response  Response received.
     * @param  int  $try  Try number, from 0.
     * @return float|null Seconds to wait, null to stop.
     */
    private function waitFor(HttpResponse $response, int $try): ?float
    {
        if ($try >= $this->retries || ! in_array($response->status, self::RETRY_STATUSES, true)) {
            return null;
        }

        $retryAfter = $response->header('retry-after');

        if (! is_numeric($retryAfter)) {
            return $this->backoff($try);
        }

        // Too long to wait: let the caller decide
        return (float) $retryAfter > $this->maxDelay ? null : (float) $retryAfter;
    }

    /**
     * Compute the doubling wait.
     *
     * @param  int  $try  Try number, from 0.
     * @return float Seconds.
     */
    private function backoff(int $try): float
    {
        return min($this->delay * (2 ** $try), $this->maxDelay);
    }

    /**
     * Log, then wait.
     *
     * @param  int  $try  Try number, from 0.
     * @param  float  $seconds  Time to wait.
     * @param  string  $url  Called URL, for the log.
     * @param  string  $reason  Why we retry.
     * @return void
     */
    private function wait(int $try, float $seconds, string $url, string $reason): void
    {
        $this->logger->warning('ChatBot: retrying API request', [
            'url' => $url,
            'reason' => $reason,
            'retry' => $try + 1,
            'of' => $this->retries,
            'wait' => $seconds,
        ]);

        ($this->sleep)($seconds);
    }
}
