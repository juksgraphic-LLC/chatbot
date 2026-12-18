<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Conversation;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Providers\ChatResponse;
use Juksgraphic\ChatBot\Providers\Usage;
use Juksgraphic\ChatBot\Rag\Source;

/**
 * One question and the bot answer.
 */
final readonly class Answer
{
    /** When the answer was created. */
    public DateTimeImmutable $createdAt;

    /** @var list<Source> Document extracts used. */
    public array $sources;

    /**
     * Create an answer.
     *
     * @param  string  $question  Question asked by the user.
     * @param  string  $content  Text answered by the bot.
     * @param  string  $model  Model that answered.
     * @param  Usage  $usage  Tokens used.
     * @param  bool  $truncated  True when cut by maxTokens.
     * @param  DateTimeImmutable|null  $createdAt  Creation time, now by default.
     * @param  array<int, Source>  $sources  Document extracts used.
     * @param  string|null  $refusalReason  Refusal code, null when answered.
     */
    public function __construct(
        /** Question asked by the user. */
        public string $question,
        /** Text answered by the bot. */
        public string $content,
        /** Model that answered. */
        public string $model = '',
        /** Tokens used. */
        public Usage $usage = new Usage,
        /** True when cut by maxTokens. */
        public bool $truncated = false,
        ?DateTimeImmutable $createdAt = null,
        array $sources = [],
        /** Refusal code, null when answered. */
        public ?string $refusalReason = null,
    ) {
        $this->createdAt = $createdAt ?? new DateTimeImmutable;
        $this->sources = array_values($sources);
    }

    /**
     * Create an answer from a model reply.
     *
     * @param  string  $question  Question asked by the user.
     * @param  ChatResponse  $response  Reply from the provider.
     * @param  array<int, Source>  $sources  Document extracts used.
     * @return self
     */
    public static function fromResponse(string $question, ChatResponse $response, array $sources = []): self
    {
        return new self(
            question: $question,
            content: $response->content,
            model: $response->model,
            usage: $response->usage,
            truncated: $response->isTruncated(),
            sources: $sources,
        );
    }

    /**
     * Create a refusal, without any API call.
     *
     * @param  string  $question  Question asked by the user.
     * @param  string  $message  Refusal text shown to the user.
     * @param  string  $reason  Refusal code, like "forbidden_topic".
     * @return self
     */
    public static function refusal(string $question, string $message, string $reason): self
    {
        return new self(question: $question, content: $message, refusalReason: $reason);
    }

    /**
     * Return a copy marked as refused.
     *
     * @param  string  $reason  Refusal code.
     * @return self
     */
    public function asRefused(string $reason): self
    {
        return new self(
            $this->question,
            $this->content,
            $this->model,
            $this->usage,
            $this->truncated,
            $this->createdAt,
            $this->sources,
            $reason,
        );
    }

    /**
     * Tell if the bot refused to answer.
     *
     * @return bool
     */
    public function isRefused(): bool
    {
        return $this->refusalReason !== null;
    }

    /**
     * Rebuild an answer from toArray() data.
     *
     * @param  array<string, mixed>  $data  Data from toArray().
     * @return self
     *
     * @throws ConfigurationException When data is missing or invalid.
     */
    public static function fromArray(array $data): self
    {
        if (! isset($data['question'], $data['answer']) || ! is_string($data['question']) || ! is_string($data['answer'])) {
            throw ConfigurationException::invalidData('answer', 'a string "question" and a string "answer"');
        }

        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];
        $sources = is_array($data['sources'] ?? null) ? $data['sources'] : [];

        return new self(
            question: $data['question'],
            content: $data['answer'],
            model: (string) ($data['model'] ?? ''),
            usage: new Usage(
                (int) ($usage['promptTokens'] ?? 0),
                (int) ($usage['completionTokens'] ?? 0),
                (int) ($usage['totalTokens'] ?? 0),
            ),
            truncated: (bool) ($data['truncated'] ?? false),
            createdAt: self::readDate($data['createdAt'] ?? null),
            sources: array_map(
                fn (mixed $source) => Source::fromArray(is_array($source) ? $source : []),
                array_values($sources),
            ),
            refusalReason: isset($data['refusalReason']) ? (string) $data['refusalReason'] : null,
        );
    }

    /**
     * Export the answer as an array.
     *
     * @return array{question: string, answer: string, refused: bool, refusalReason: string|null, sources: list<array{file: string, chunk: int, excerpt: string, score: float}>, model: string, usage: array{promptTokens: int, completionTokens: int, totalTokens: int}, truncated: bool, createdAt: string}
     */
    public function toArray(): array
    {
        return [
            'question' => $this->question,
            'answer' => $this->content,
            'refused' => $this->isRefused(),
            'refusalReason' => $this->refusalReason,
            'sources' => array_map(fn (Source $source) => $source->toArray(), $this->sources),
            'model' => $this->model,
            'usage' => $this->usage->toArray(),
            'truncated' => $this->truncated,
            'createdAt' => $this->createdAt->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * Turn the user and bot text into messages.
     *
     * @return array{0: Message, 1: Message}
     */
    public function toMessages(): array
    {
        return [Message::user($this->question), Message::assistant($this->content)];
    }

    /**
     * Read a date string, if any.
     *
     * @param  mixed  $value  Date string or null.
     * @return DateTimeImmutable|null
     *
     * @throws ConfigurationException When the date is invalid.
     */
    private static function readDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable((string) $value);
        } catch (Exception) {
            throw ConfigurationException::invalidData('createdAt', 'a valid date');
        }
    }
}
