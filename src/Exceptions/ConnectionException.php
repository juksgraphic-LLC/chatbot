<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Exceptions;

/**
 * Thrown when no HTTP response was received.
 */
final class ConnectionException extends ChatBotException
{
    /**
     * Create an error for a failed request.
     *
     * @param  string  $url  URL that was called.
     * @param  string  $error  Transport error text.
     * @return self
     */
    public static function failed(string $url, string $error): self
    {
        return new self("Could not reach \"{$url}\": {$error}.");
    }

    /**
     * Create an error for an empty fake queue.
     *
     * @return self
     */
    public static function noFakeResponse(): self
    {
        return new self('The fake HTTP client has no response left.');
    }
}
