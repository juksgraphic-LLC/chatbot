<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Conversation;

use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * History of one chat: a list of answers.
 *
 * Answers are the single source of truth.
 * API messages are built from them.
 */
final class Conversation
{
    /** Allowed id format: safe for URLs and databases. */
    public const string ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    /** Unique id, used for storage. */
    public readonly string $id;

    /** @var list<Answer> Answers, oldest first. */
    private array $answers = [];

    /**
     * Create a conversation.
     *
     * @param  string|null  $id  Existing id, or null for a new one.
     * @param  array<int, Answer>  $answers  Answers to start with.
     *
     * @throws ConfigurationException When the id is empty or unsafe.
     */
    public function __construct(?string $id = null, array $answers = [])
    {
        if ($id !== null && trim($id) === '') {
            throw ConfigurationException::emptyValue('id');
        }

        if ($id !== null && preg_match(self::ID_PATTERN, $id) !== 1) {
            throw ConfigurationException::invalidData('id', '1 to 64 letters, digits, "-" or "_"');
        }

        $this->id = $id ?? bin2hex(random_bytes(16));

        foreach ($answers as $answer) {
            $this->add($answer);
        }
    }

    /**
     * Rebuild a conversation from toArray() data.
     *
     * @param  array<string, mixed>  $data  Data from toArray().
     * @return self
     *
     * @throws ConfigurationException When data is invalid.
     */
    public static function fromArray(array $data): self
    {
        $answers = $data['answers'] ?? [];

        if (! is_array($answers)) {
            throw ConfigurationException::invalidData('answers', 'a list');
        }

        $items = [];

        foreach ($answers as $answer) {
            if (! is_array($answer)) {
                throw ConfigurationException::invalidData('answers', 'a list of arrays');
            }

            $items[] = Answer::fromArray($answer);
        }

        $id = isset($data['id']) ? (string) $data['id'] : null;

        return new self($id, $items);
    }

    /**
     * Add an answer at the end.
     *
     * @param  Answer  $answer  New answer.
     * @return self
     */
    public function add(Answer $answer): self
    {
        $this->answers[] = $answer;

        return $this;
    }

    /**
     * Get every answer, oldest first.
     *
     * @return list<Answer>
     */
    public function answers(): array
    {
        return $this->answers;
    }

    /**
     * Get every question, oldest first.
     *
     * @return list<string>
     */
    public function questions(): array
    {
        return array_map(fn (Answer $answer) => $answer->question, $this->answers);
    }

    /**
     * Get the latest answer.
     *
     * @return Answer|null Null when empty.
     */
    public function last(): ?Answer
    {
        return $this->answers === [] ? null : $this->answers[array_key_last($this->answers)];
    }

    /**
     * Turn the latest answers into API messages.
     *
     * Refused answers are skipped: the model never
     * sees blocked questions again.
     *
     * @param  int|null  $limit  Max answers to keep, null for all.
     * @return list<Message> User and assistant messages, in order.
     *
     * @throws ConfigurationException When the limit is negative.
     */
    public function messages(?int $limit = null): array
    {
        if ($limit !== null && $limit < 0) {
            throw ConfigurationException::outOfRange('limit', $limit, 0, PHP_INT_MAX);
        }

        if ($limit === 0) {
            return [];
        }

        $answered = array_values(array_filter($this->answers, fn (Answer $answer) => ! $answer->isRefused()));

        // Keep only the latest answers
        $answers = $limit === null ? $answered : array_slice($answered, -$limit);

        $messages = [];

        foreach ($answers as $answer) {
            array_push($messages, ...$answer->toMessages());
        }

        return $messages;
    }

    /**
     * Get a short title: the first question.
     *
     * @param  int  $length  Max characters.
     * @return string Empty when there is no answer.
     */
    public function title(int $length = 80): string
    {
        $first = $this->answers[0]->question ?? '';

        return mb_strlen($first) > $length ? rtrim(mb_substr($first, 0, $length - 1)).'…' : $first;
    }

    /**
     * Count the answers.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->answers);
    }

    /**
     * Tell if there is no answer yet.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->answers === [];
    }

    /**
     * Remove every answer, keep the id.
     *
     * @return self
     */
    public function clear(): self
    {
        $this->answers = [];

        return $this;
    }

    /**
     * Export the conversation as an array.
     *
     * @return array{id: string, answers: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'answers' => array_map(fn (Answer $answer) => $answer->toArray(), $this->answers),
        ];
    }
}
