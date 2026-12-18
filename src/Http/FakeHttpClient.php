<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Http;

use Juksgraphic\ChatBot\Contracts\StreamingHttpClientInterface;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;

/**
 * HTTP client for tests: no network at all.
 *
 * Returns queued responses and records each request.
 * stream() gives the body in small pieces,
 * like a real network.
 */
final class FakeHttpClient implements StreamingHttpClientInterface
{
    /** @var list<HttpResponse> Responses waiting to be returned. */
    private array $queue = [];

    /** @var list<array{url: string, headers: array<string, string>, body: array<string, mixed>}> Sent requests. */
    private array $sent = [];

    /**
     * Create a fake client.
     *
     * @param  array<int, HttpResponse>  $responses  Responses returned in order.
     */
    public function __construct(array $responses = [])
    {
        foreach ($responses as $response) {
            $this->push($response);
        }
    }

    /**
     * Build a JSON response quickly.
     *
     * @param  array<string, mixed>  $body  Data returned as JSON.
     * @param  int  $status  HTTP status code.
     * @param  array<string, string>  $headers  Response headers.
     * @return HttpResponse
     */
    public static function response(array $body, int $status = 200, array $headers = []): HttpResponse
    {
        return new HttpResponse($status, (string) json_encode($body), $headers);
    }

    /**
     * Build a streamed chat reply (Server-Sent Events).
     *
     * @param  list<string>  $pieces  Text pieces, in order.
     * @param  array<string, int>  $usage  Usage in the last chunk.
     * @param  string  $finishReason  Why the model stopped.
     * @return HttpResponse
     */
    public static function sse(array $pieces, array $usage = ['prompt_tokens' => 10, 'completion_tokens' => 3, 'total_tokens' => 13], string $finishReason = 'stop'): HttpResponse
    {
        $event = fn (array $data) => 'data: '.json_encode($data)."\n\n";
        $chunk = fn (array $choice, array $extra = []) => ['object' => 'chat.completion.chunk', 'model' => 'fake-model', 'choices' => [['index' => 0, ...$choice]], ...$extra];

        $body = $event($chunk(['delta' => ['role' => 'assistant']]));

        foreach ($pieces as $piece) {
            $body .= $event($chunk(['delta' => ['content' => $piece]]));
        }

        $body .= $event($chunk(['delta' => [], 'finish_reason' => $finishReason], ['usage' => $usage]));
        $body .= "data: [DONE]\n\n";

        return new HttpResponse(200, $body, ['content-type' => 'text/event-stream']);
    }

    /**
     * Add a response to the queue.
     *
     * @param  HttpResponse  $response  Next response to return.
     * @return self
     */
    public function push(HttpResponse $response): self
    {
        $this->queue[] = $response;

        return $this;
    }

    /**
     * Record the request and return the next response.
     *
     * @param  string  $url  Full URL to call.
     * @param  array<string, string>  $headers  Extra request headers.
     * @param  array<string, mixed>  $body  Data sent as JSON.
     * @return HttpResponse
     *
     * @throws ConnectionException When the queue is empty.
     */
    public function post(string $url, array $headers, array $body): HttpResponse
    {
        $this->sent[] = ['url' => $url, 'headers' => $headers, 'body' => $body];

        $response = array_shift($this->queue);

        if ($response === null) {
            throw ConnectionException::noFakeResponse();
        }

        return $response;
    }

    /**
     * Record the request and stream the next response.
     *
     * A 2xx body is given in 7-byte pieces, so
     * events are split like on a real network.
     *
     * @param  string  $url  Full URL to call.
     * @param  array<string, string>  $headers  Extra request headers.
     * @param  array<string, mixed>  $body  Data sent as JSON.
     * @param  callable(string): void  $onData  Gets each body piece.
     * @return HttpResponse
     *
     * @throws ConnectionException When the queue is empty.
     */
    public function stream(string $url, array $headers, array $body, callable $onData): HttpResponse
    {
        $response = $this->post($url, $headers, $body);

        if ($response->isSuccess()) {
            foreach (str_split($response->body, 7) as $piece) {
                $onData($piece);
            }
        }

        return $response;
    }

    /**
     * Get every recorded request.
     *
     * @return list<array{url: string, headers: array<string, string>, body: array<string, mixed>}>
     */
    public function requests(): array
    {
        return $this->sent;
    }

    /**
     * Get the last recorded request.
     *
     * @return array{url: string, headers: array<string, string>, body: array<string, mixed>}|null
     */
    public function lastRequest(): ?array
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }
}
