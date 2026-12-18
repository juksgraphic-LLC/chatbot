<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Conversation;

/**
 * One message sent to the API.
 */
final readonly class Message
{
    /**
     * Create a message.
     *
     * @param  Role  $role  Who wrote it.
     * @param  string  $content  Message text.
     */
    public function __construct(
        /** Who wrote it. */
        public Role $role,
        /** Message text. */
        public string $content,
    ) {}

    /**
     * Create a system message.
     *
     * @param  string  $content  Instructions for the model.
     * @return self
     */
    public static function system(string $content): self
    {
        return new self(Role::System, $content);
    }

    /**
     * Create a user message.
     *
     * @param  string  $content  Question text.
     * @return self
     */
    public static function user(string $content): self
    {
        return new self(Role::User, $content);
    }

    /**
     * Create an assistant message.
     *
     * @param  string  $content  Model reply text.
     * @return self
     */
    public static function assistant(string $content): self
    {
        return new self(Role::Assistant, $content);
    }

    /**
     * Export in the API message format.
     *
     * @return array{role: string, content: string}
     */
    public function toArray(): array
    {
        return ['role' => $this->role->value, 'content' => $this->content];
    }
}
