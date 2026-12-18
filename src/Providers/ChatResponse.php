<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Providers;

use Juksgraphic\ChatBot\Exceptions\ApiException;

/**
 * Model reply read from the API.
 */
final readonly class ChatResponse
{
    /**
     * Create a chat response.
     *
     * @param  string  $content  Text written by the model.
     * @param  string  $model  Model that answered.
     * @param  string  $finishReason  Why it stopped, like "stop".
     * @param  Usage  $usage  Tokens used.
     * @param  array<string, mixed>  $raw  Full API data, for debugging.
     */
    public function __construct(
        /** Text written by the model. */
        public string $content,
        /** Model that answered. */
        public string $model,
        /** Why it stopped, like "stop". */
        public string $finishReason,
        /** Tokens used. */
        public Usage $usage,
        /** @var array<string, mixed> Full API data, for debugging. */
        public array $raw = [],
    ) {}

    /**
     * Build a response from decoded API JSON.
     *
     * @param  array<string, mixed>  $data  Decoded API body.
     * @return self
     *
     * @throws ApiException When "choices" is missing.
     */
    public static function fromApi(array $data): self
    {
        $choice = $data['choices'][0] ?? null;

        if (! is_array($choice) || ! isset($choice['message']) || ! is_array($choice['message'])) {
            throw ApiException::invalidResponse('missing "choices[0].message"', 200, (string) json_encode($data));
        }

        return new self(
            content: (string) ($choice['message']['content'] ?? ''),
            model: (string) ($data['model'] ?? ''),
            finishReason: (string) ($choice['finish_reason'] ?? ''),
            usage: Usage::fromApi(is_array($data['usage'] ?? null) ? $data['usage'] : []),
            raw: $data,
        );
    }

    /**
     * Tell if the answer was cut by maxTokens.
     *
     * @return bool
     */
    public function isTruncated(): bool
    {
        return $this->finishReason === 'length';
    }

    /**
     * Export the response as an array.
     *
     * Raw API data is left out.
     *
     * @return array{content: string, model: string, finishReason: string, usage: array{promptTokens: int, completionTokens: int, totalTokens: int}}
     */
    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'model' => $this->model,
            'finishReason' => $this->finishReason,
            'usage' => $this->usage->toArray(),
        ];
    }
}
