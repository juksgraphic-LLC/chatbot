<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Exceptions\StorageException;

/**
 * Strategy: where computed vectors are kept.
 *
 * A cache: each text is embedded only once,
 * even across requests with a lasting store.
 */
interface VectorStoreInterface
{
    /**
     * Find saved vectors.
     *
     * @param  list<string>  $keys  Vector keys.
     * @return array<string, list<float>> Found vectors only, by key.
     *
     * @throws StorageException When reading fails.
     */
    public function find(array $keys): array;

    /**
     * Save vectors, replacing same keys.
     *
     * @param  array<string, list<float>>  $vectors  Vectors by key.
     * @return void
     *
     * @throws StorageException When writing fails.
     */
    public function save(array $vectors): void;

    /**
     * Remove every vector.
     *
     * @return void
     *
     * @throws StorageException When writing fails.
     */
    public function clear(): void;

    /**
     * Count saved vectors.
     *
     * @return int
     *
     * @throws StorageException When reading fails.
     */
    public function count(): int;
}
