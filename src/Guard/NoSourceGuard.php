<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Guard;

use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Contracts\GuardInterface;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Rag\Source;

/**
 * In strict mode, refuses when no document matches.
 *
 * Does nothing without strict mode or
 * without a knowledge base.
 */
final readonly class NoSourceGuard implements GuardInterface
{
    /**
     * Create a no source guard.
     *
     * @param  float  $minScore  Best score needed, 0 accepts any match.
     *
     * @throws ConfigurationException When negative.
     */
    public function __construct(
        /** Best score needed, 0 accepts any match. */
        public float $minScore = 0.0,
    ) {
        if ($minScore < 0) {
            throw ConfigurationException::outOfRange('minScore', $minScore, 0, PHP_INT_MAX);
        }
    }

    /**
     * Refuse when strict and nothing relevant was found.
     *
     * @param  string  $question  Not used.
     * @param  Scope  $scope  Gives strict mode.
     * @param  list<Source>|null  $sources  Found extracts.
     * @return GuardResult
     */
    public function check(string $question, Scope $scope, ?array $sources): GuardResult
    {
        if (! $scope->strict || $sources === null) {
            return GuardResult::allow();
        }

        $best = max([0.0, ...array_map(fn (Source $source) => $source->score, $sources)]);

        if ($sources === [] || $best < $this->minScore) {
            return GuardResult::refuse(GuardResult::NO_SOURCE, sprintf('Best score %.2f, min %.2f.', $best, $this->minScore));
        }

        return GuardResult::allow();
    }
}
