<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Providers\ChatResponse;

/**
 * Strategy: which API we talk to.
 *
 * A provider knows the URL and the format.
 * It uses an HttpClientInterface to send requests.
 */
interface ProviderInterface
{
    /**
     * Send messages and get the model reply.
     *
     * @param  array<int, array{role: string, content: string}>  $messages  Chat messages, in order.
     * @param  ModelOptions  $options  Model and generation settings.
     * @return ChatResponse
     *
     * @throws ConfigurationException When messages are empty or invalid.
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     */
    public function chat(array $messages, ModelOptions $options): ChatResponse;
}
