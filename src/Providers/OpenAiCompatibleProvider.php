<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Providers;

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Contracts\HttpClientInterface;
use Juksgraphic\ChatBot\Contracts\StreamingHttpClientInterface;
use Juksgraphic\ChatBot\Contracts\StreamingProviderInterface;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;

/**
 * Provider for every "/chat/completions" API.
 *
 * Works with Cerebras, OpenAI, Groq, Ollama...
 * Streams when the client can stream.
 */
final readonly class OpenAiCompatibleProvider implements StreamingProviderInterface
{
    /** Path added after the base URL. */
    public const string CHAT_PATH = '/chat/completions';

    /** Roles accepted by the API. */
    public const array ROLES = ['system', 'user', 'assistant'];

    /** Clean base URL, without trailing slash. */
    public string $baseUrl;

    /**
     * Create the provider.
     *
     * @param  string|BaseUrl  $baseUrl  Known provider or custom URL.
     * @param  HttpClientInterface  $client  Client that sends requests.
     *
     * @throws ConfigurationException When the URL is invalid.
     */
    public function __construct(
        string|BaseUrl $baseUrl,
        /** Client that sends requests. */
        private HttpClientInterface $client,
    ) {
        $this->baseUrl = BaseUrl::resolve($baseUrl);
    }

    /**
     * Send messages and get the model reply.
     *
     * @param  array<int, array{role: string, content: string}>  $messages  Chat messages, in order.
     * @param  ModelOptions  $options  Model and generation settings.
     * @return ChatResponse
     *
     * @throws ConfigurationException When messages are empty or invalid.
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     */
    public function chat(array $messages, ModelOptions $options): ChatResponse
    {
        $this->checkMessages($messages);

        $body = [...$options->toRequest(), 'messages' => array_values($messages)];

        $response = $this->client->post($this->baseUrl.self::CHAT_PATH, [], $body);

        if (! $response->isSuccess()) {
            $retryAfter = $response->header('retry-after');

            throw ApiException::fromStatus(
                $response->status,
                $response->body,
                is_numeric($retryAfter) ? (int) $retryAfter : null,
            );
        }

        return ChatResponse::fromApi($response->json());
    }

    /**
     * Send messages and stream the reply.
     *
     * @param  array<int, array{role: string, content: string}>  $messages  Chat messages, in order.
     * @param  ModelOptions  $options  Model and generation settings.
     * @param  callable(string): void  $onText  Gets each new piece of text.
     * @return ChatResponse The full reply, once finished.
     *
     * @throws ConfigurationException When messages are invalid or the client cannot stream.
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     */
    public function stream(array $messages, ModelOptions $options, callable $onText): ChatResponse
    {
        $this->checkMessages($messages);

        if (! $this->client instanceof StreamingHttpClientInterface) {
            throw ConfigurationException::invalidData('client', 'a StreamingHttpClientInterface to stream');
        }

        $body = [
            ...$options->toRequest(),
            'messages' => array_values($messages),
            'stream' => true,
            'stream_options' => ['include_usage' => true],
        ];

        $parser = new SseParser;
        $reply = new StreamedReply;

        $response = $this->client->stream(
            $this->baseUrl.self::CHAT_PATH,
            ['Accept' => 'text/event-stream'],
            $body,
            function (string $bytes) use ($parser, $reply, $onText): void {
                foreach ($parser->feed($bytes) as $data) {
                    $reply->add($data, $onText);
                }
            },
        );

        if (! $response->isSuccess()) {
            $retryAfter = $response->header('retry-after');

            throw ApiException::fromStatus(
                $response->status,
                $response->body,
                is_numeric($retryAfter) ? (int) $retryAfter : null,
            );
        }

        foreach ($parser->finish() as $data) {
            $reply->add($data, $onText);
        }

        return $reply->response();
    }

    /**
     * Check the message list format.
     *
     * @param  array<int, mixed>  $messages  Messages to check.
     * @return void
     *
     * @throws ConfigurationException When a message is invalid.
     */
    private function checkMessages(array $messages): void
    {
        if ($messages === []) {
            throw ConfigurationException::emptyValue('messages');
        }

        foreach ($messages as $index => $message) {
            $role = is_array($message) ? ($message['role'] ?? null) : null;
            $content = is_array($message) ? ($message['content'] ?? null) : null;

            if (! in_array($role, self::ROLES, true) || ! is_string($content)) {
                throw ConfigurationException::invalidMessage($index);
            }
        }
    }
}
