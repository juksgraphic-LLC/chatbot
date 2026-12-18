<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Providers\ChatResponse;

/**
 * Strategy: a provider that can stream the reply.
 */
interface StreamingProviderInterface extends ProviderInterface
{
    /**
     * Send messages and get the reply piece by piece.
     *
     * @param  array<int, array{role: string, content: string}>  $messages  Chat messages, in order.
     * @param  ModelOptions  $options  Model and generation settings.
     * @param  callable(string): void  $onText  Gets each new piece of text.
     * @return ChatResponse The full reply, once finished.
     *
     * @throws ConfigurationException When messages are invalid or the client cannot stream.
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     */
    public function stream(array $messages, ModelOptions $options, callable $onText): ChatResponse;
}
