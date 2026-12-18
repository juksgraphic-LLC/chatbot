<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Guard;

use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Contracts\GuardInterface;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * Refuses questions longer than a limit.
 *
 * Protects costs and blocks huge pasted prompts.
 */
final readonly class QuestionLengthGuard implements GuardInterface
{
    /**
     * Create a length guard.
     *
     * @param  int  $maxChars  Longest question, in characters.
     *
     * @throws ConfigurationException When below 1.
     */
    public function __construct(
        /** Longest question, in characters. */
        public int $maxChars = 4000,
    ) {
        if ($maxChars < 1) {
            throw ConfigurationException::outOfRange('maxChars', $maxChars, 1, PHP_INT_MAX);
        }
    }

    /**
     * Refuse when the question is too long.
     *
     * @param  string  $question  User question.
     * @param  Scope  $scope  Not used.
     * @param  array<int, mixed>|null  $sources  Not used.
     * @return GuardResult
     */
    public function check(string $question, Scope $scope, ?array $sources): GuardResult
    {
        $length = mb_strlen($question);

        if ($length > $this->maxChars) {
            return GuardResult::refuse(GuardResult::TOO_LONG, "{$length} characters, max {$this->maxChars}.");
        }

        return GuardResult::allow();
    }
}
