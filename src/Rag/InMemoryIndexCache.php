<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

use Juksgraphic\ChatBot\Contracts\IndexCacheInterface;

/**
 * Keeps chunks in PHP memory.
 *
 * Useful for tests and long-running workers.
 */
final class InMemoryIndexCache implements IndexCacheInterface
{
    /** @var array<string, list<Chunk>> Chunks by key. */
    private array $indexes = [];

    /** Number of get() calls that found chunks. */
    public int $hits = 0;

    /**
     * Get the chunks saved for a key.
     *
     * @param  string  $key  Fingerprint.
     * @return list<Chunk>|null
     */
    public function get(string $key): ?array
    {
        if (! isset($this->indexes[$key])) {
            return null;
        }

        $this->hits++;

        return $this->indexes[$key];
    }

    /**
     * Save the chunks for a key.
     *
     * @param  string  $key  Fingerprint.
     * @param  list<Chunk>  $chunks  Chunks to keep.
     * @return void
     */
    public function set(string $key, array $chunks): void
    {
        $this->indexes[$key] = array_values($chunks);
    }

    /**
     * Remove every saved index.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->indexes = [];
    }
}
