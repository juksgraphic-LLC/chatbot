<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Config\Persona;
use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Rag\Source;

/**
 * Strategy: how the system prompt is written.
 *
 * Turns the bot setup into model instructions.
 */
interface PromptBuilderInterface
{
    /**
     * Write the system prompt.
     *
     * @param  Persona  $persona  Who the bot is.
     * @param  Scope  $scope  What the bot may answer.
     * @param  list<Source>|null  $sources  Found extracts, null without knowledge base.
     * @return string Instructions for the model.
     */
    public function build(Persona $persona, Scope $scope, ?array $sources = null): string;
}
