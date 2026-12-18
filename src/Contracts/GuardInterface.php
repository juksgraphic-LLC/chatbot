<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Guard\GuardResult;
use Juksgraphic\ChatBot\Rag\Source;

/**
 * Strategy: decide before calling the API.
 *
 * A refused question never reaches the model:
 * no tokens are spent.
 */
interface GuardInterface
{
    /**
     * Check a question.
     *
     * @param  string  $question  User question.
     * @param  Scope  $scope  Topics and strict mode.
     * @param  list<Source>|null  $sources  Found extracts, null without knowledge base.
     * @return GuardResult Allow or refuse.
     */
    public function check(string $question, Scope $scope, ?array $sources): GuardResult;
}
