<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Rag\Chunk;

/**
 * Strategy: where cut chunks are kept between requests.
 *
 * With a cache, files are read and cut only
 * when they change, not on every request.
 */
interface IndexCacheInterface
{
    /**
     * Get the chunks saved for a key.
     *
     * @param  string  $key  Fingerprint of files and settings.
     * @return list<Chunk>|null Null when missing or damaged.
     */
    public function get(string $key): ?array;

    /**
     * Save the chunks for a key.
     *
     * @param  string  $key  Fingerprint of files and settings.
     * @param  list<Chunk>  $chunks  Chunks to keep.
     * @return void
     */
    public function set(string $key, array $chunks): void;

    /**
     * Remove every saved index.
     *
     * @return void
     */
    public function clear(): void;
}
