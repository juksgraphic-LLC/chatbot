<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Providers;

/**
 * Tokens used by one API call.
 */
final readonly class Usage
{
    /**
     * Create a usage record.
     *
     * @param  int  $promptTokens  Tokens sent to the model.
     * @param  int  $completionTokens  Tokens written by the model.
     * @param  int  $totalTokens  Sum of both.
     */
    public function __construct(
        /** Tokens sent to the model. */
        public int $promptTokens = 0,
        /** Tokens written by the model. */
        public int $completionTokens = 0,
        /** Sum of both. */
        public int $totalTokens = 0,
    ) {}

    /**
     * Build usage from the API "usage" field.
     *
     * @param  array<string, mixed>  $data  Raw API usage data.
     * @return self Zero values when fields are missing.
     */
    public static function fromApi(array $data): self
    {
        $prompt = (int) ($data['prompt_tokens'] ?? 0);
        $completion = (int) ($data['completion_tokens'] ?? 0);

        return new self($prompt, $completion, (int) ($data['total_tokens'] ?? $prompt + $completion));
    }

    /**
     * Export usage as an array.
     *
     * @return array{promptTokens: int, completionTokens: int, totalTokens: int}
     */
    public function toArray(): array
    {
        return [
            'promptTokens' => $this->promptTokens,
            'completionTokens' => $this->completionTokens,
            'totalTokens' => $this->totalTokens,
        ];
    }
}
