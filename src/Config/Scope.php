<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Config;

use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * Which topics the bot may answer.
 *
 * Immutable: each "with" method returns a copy.
 */
final readonly class Scope
{
    /** Default message when a question is refused. */
    public const string DEFAULT_REFUSAL = 'Sorry, I can only answer questions related to my topic.';

    /** @var list<string> Topics the bot may answer. */
    public array $allowedTopics;

    /** @var list<string> Topics the bot must refuse. */
    public array $forbiddenTopics;

    /**
     * Create a scope.
     *
     * @param  array<int, string>  $allowedTopics  Topics the bot may answer.
     * @param  array<int, string>  $forbiddenTopics  Topics the bot must refuse.
     * @param  string  $refusalMessage  Text sent when refusing.
     * @param  bool  $strict  Answer only from given documents.
     *
     * @throws ConfigurationException When the refusal message is empty.
     */
    public function __construct(
        array $allowedTopics = [],
        array $forbiddenTopics = [],
        /** Text sent when refusing. */
        public string $refusalMessage = self::DEFAULT_REFUSAL,
        /** Answer only from given documents. */
        public bool $strict = false,
    ) {
        if (trim($refusalMessage) === '') {
            throw ConfigurationException::emptyValue('refusalMessage');
        }

        $this->allowedTopics = self::cleanTopics($allowedTopics);
        $this->forbiddenTopics = self::cleanTopics($forbiddenTopics);
    }

    /**
     * Build a scope from an array.
     *
     * @param  array{allowedTopics?: array<int, string>, forbiddenTopics?: array<int, string>, refusalMessage?: string, strict?: bool}  $data  Scope values.
     * @return self
     *
     * @throws ConfigurationException When the refusal message is empty.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            allowedTopics: $data['allowedTopics'] ?? [],
            forbiddenTopics: $data['forbiddenTopics'] ?? [],
            refusalMessage: $data['refusalMessage'] ?? self::DEFAULT_REFUSAL,
            strict: $data['strict'] ?? false,
        );
    }

    /**
     * Return a copy with other allowed topics.
     *
     * @param  array<int, string>  $topics  New allowed topics.
     * @return self
     */
    public function withAllowedTopics(array $topics): self
    {
        return new self($topics, $this->forbiddenTopics, $this->refusalMessage, $this->strict);
    }

    /**
     * Return a copy with other forbidden topics.
     *
     * @param  array<int, string>  $topics  New forbidden topics.
     * @return self
     */
    public function withForbiddenTopics(array $topics): self
    {
        return new self($this->allowedTopics, $topics, $this->refusalMessage, $this->strict);
    }

    /**
     * Return a copy with another refusal message.
     *
     * @param  string  $message  New refusal text.
     * @return self
     *
     * @throws ConfigurationException When the message is empty.
     */
    public function withRefusalMessage(string $message): self
    {
        return new self($this->allowedTopics, $this->forbiddenTopics, $message, $this->strict);
    }

    /**
     * Return a copy with another strict mode.
     *
     * @param  bool  $strict  Answer only from documents.
     * @return self
     */
    public function withStrict(bool $strict): self
    {
        return new self($this->allowedTopics, $this->forbiddenTopics, $this->refusalMessage, $strict);
    }

    /**
     * Tell if any topic limit is set.
     *
     * @return bool True when topics or strict mode are set.
     */
    public function hasLimits(): bool
    {
        return $this->allowedTopics !== [] || $this->forbiddenTopics !== [] || $this->strict;
    }

    /**
     * Export the scope as an array.
     *
     * @return array{allowedTopics: list<string>, forbiddenTopics: list<string>, refusalMessage: string, strict: bool}
     */
    public function toArray(): array
    {
        return [
            'allowedTopics' => $this->allowedTopics,
            'forbiddenTopics' => $this->forbiddenTopics,
            'refusalMessage' => $this->refusalMessage,
            'strict' => $this->strict,
        ];
    }

    /**
     * Trim topics, drop empty ones and duplicates.
     *
     * @param  array<int, string>  $topics  Raw topics.
     * @return list<string>
     */
    private static function cleanTopics(array $topics): array
    {
        $clean = array_map(trim(...), $topics);
        $clean = array_filter($clean, fn (string $topic) => $topic !== '');

        return array_values(array_unique($clean));
    }
}
