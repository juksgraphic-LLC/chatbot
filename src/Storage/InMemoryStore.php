<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Storage;

use DateTimeImmutable;
use DateTimeInterface;
use Juksgraphic\ChatBot\Contracts\ConversationStoreInterface;
use Juksgraphic\ChatBot\Conversation\Conversation;

/**
 * Keeps conversations in PHP memory.
 *
 * Lost at the end of the request.
 * Good for tests and scripts.
 */
final class InMemoryStore implements ConversationStoreInterface
{
    /** @var array<string, array{data: array{id: string, answers: list<array<string, mixed>>}, updatedAt: string}> Saved copies by id. */
    private array $items = [];

    /**
     * Load a conversation by id.
     *
     * @param  string  $id  Conversation id.
     * @return Conversation|null Null when not found.
     */
    public function load(string $id): ?Conversation
    {
        $item = $this->items[$id] ?? null;

        // Rebuild a fresh copy, never share objects
        return $item === null ? null : Conversation::fromArray($item['data']);
    }

    /**
     * Save a copy of a conversation.
     *
     * @param  Conversation  $conversation  Conversation to save.
     * @return void
     */
    public function save(Conversation $conversation): void
    {
        // Remove first so the newest is last
        unset($this->items[$conversation->id]);

        $this->items[$conversation->id] = [
            'data' => $conversation->toArray(),
            'updatedAt' => (new DateTimeImmutable)->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * Delete a conversation. Unknown ids are ignored.
     *
     * @param  string  $id  Conversation id.
     * @return void
     */
    public function delete(string $id): void
    {
        unset($this->items[$id]);
    }

    /**
     * List saved conversations, newest first.
     *
     * @return list<array{id: string, title: string, answers: int, updatedAt: string}>
     */
    public function all(): array
    {
        $list = [];

        foreach (array_reverse($this->items) as $id => $item) {
            $conversation = Conversation::fromArray($item['data']);

            $list[] = [
                'id' => (string) $id,
                'title' => $conversation->title(),
                'answers' => $conversation->count(),
                'updatedAt' => $item['updatedAt'],
            ];
        }

        return $list;
    }
}
