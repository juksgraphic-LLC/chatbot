<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Guard;

use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Contracts\GuardInterface;
use Juksgraphic\ChatBot\Rag\Tokenizer;

/**
 * Refuses questions that name a forbidden topic.
 *
 * A topic matches when all its words are in
 * the question. Words are compared like in
 * search: no case, no accents, no plural.
 */
final readonly class ForbiddenTopicsGuard implements GuardInterface
{
    /**
     * Create a forbidden topics guard.
     *
     * @param  Tokenizer  $tokenizer  Turns text into words.
     */
    public function __construct(
        /** Turns text into words. */
        private Tokenizer $tokenizer = new Tokenizer,
    ) {}

    /**
     * Refuse when a forbidden topic is found.
     *
     * @param  string  $question  User question.
     * @param  Scope  $scope  Gives the forbidden topics.
     * @param  array<int, mixed>|null  $sources  Not used.
     * @return GuardResult
     */
    public function check(string $question, Scope $scope, ?array $sources): GuardResult
    {
        if ($scope->forbiddenTopics === []) {
            return GuardResult::allow();
        }

        $questionWords = array_flip($this->tokenizer->tokenize($question));

        foreach ($scope->forbiddenTopics as $topic) {
            $topicWords = $this->tokenizer->tokenize($topic);

            // Every topic word must be in the question
            $missing = array_filter($topicWords, fn (string $word) => ! isset($questionWords[$word]));

            if ($topicWords !== [] && $missing === []) {
                return GuardResult::refuse(GuardResult::FORBIDDEN_TOPIC, "Topic \"{$topic}\".");
            }
        }

        return GuardResult::allow();
    }
}
