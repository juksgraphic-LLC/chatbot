<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Providers;

use Juksgraphic\ChatBot\Exceptions\ApiException;

/**
 * Builds a ChatResponse from stream chunks.
 *
 * Reads "chat.completion.chunk" events: text in
 * delta.content, usage in the last chunk.
 * Reasoning text (delta.reasoning) is skipped.
 */
final class StreamedReply
{
    /** Text received so far. */
    private string $content = '';

    /** Model named by the API. */
    private string $model = '';

    /** Why the model stopped. */
    private string $finishReason = '';

    /** @var array<string, mixed> Usage of the last chunk. */
    private array $usage = [];

    /** True after "[DONE]". */
    private bool $done = false;

    /**
     * Read one event.
     *
     * @param  string  $data  Event data: JSON or "[DONE]".
     * @param  callable(string): void  $onText  Gets each new piece of text.
     * @return void
     *
     * @throws ApiException When the event is not JSON or is an error.
     */
    public function add(string $data, callable $onText): void
    {
        if ($this->done || trim($data) === '') {
            return;
        }

        if (trim($data) === '[DONE]') {
            $this->done = true;

            return;
        }

        $chunk = json_decode($data, true);

        if (! is_array($chunk)) {
            throw ApiException::invalidResponse('a stream event is not JSON', 200, $data);
        }

        if (isset($chunk['error'])) {
            throw ApiException::invalidResponse('the stream sent an error', 200, $data);
        }

        $this->model = is_string($chunk['model'] ?? null) ? $chunk['model'] : $this->model;
        $this->usage = is_array($chunk['usage'] ?? null) ? $chunk['usage'] : $this->usage;

        $choice = is_array($chunk['choices'][0] ?? null) ? $chunk['choices'][0] : [];
        $this->finishReason = is_string($choice['finish_reason'] ?? null) ? $choice['finish_reason'] : $this->finishReason;

        $text = $choice['delta']['content'] ?? null;

        if (is_string($text) && $text !== '') {
            $this->content .= $text;
            $onText($text);
        }
    }

    /**
     * Get the full reply.
     *
     * @return ChatResponse
     */
    public function response(): ChatResponse
    {
        return new ChatResponse(
            content: $this->content,
            model: $this->model,
            finishReason: $this->finishReason,
            usage: Usage::fromApi($this->usage),
            raw: ['streamed' => true, 'usage' => $this->usage],
        );
    }
}
