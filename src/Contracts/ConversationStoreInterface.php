<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Conversation\Conversation;
use Juksgraphic\ChatBot\Exceptions\StorageException;

/**
 * Strategy: where conversations are saved.
 *
 * A store only sees its own owner's conversations.
 */
interface ConversationStoreInterface
{
    /**
     * Load a conversation by id.
     *
     * @param  string  $id  Conversation id.
     * @return Conversation|null Null when not found.
     *
     * @throws StorageException When loading fails.
     */
    public function load(string $id): ?Conversation;

    /**
     * Save a conversation, replacing older data.
     *
     * @param  Conversation  $conversation  Conversation to save.
     * @return void
     *
     * @throws StorageException When saving fails or owner differs.
     */
    public function save(Conversation $conversation): void;

    /**
     * Delete a conversation. Unknown ids are ignored.
     *
     * @param  string  $id  Conversation id.
     * @return void
     *
     * @throws StorageException When deleting fails.
     */
    public function delete(string $id): void;

    /**
     * List saved conversations, newest first.
     *
     * @return list<array{id: string, title: string, answers: int, updatedAt: string}>
     *
     * @throws StorageException When listing fails.
     */
    public function all(): array;
}
