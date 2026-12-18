<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Embeddings;

use Juksgraphic\ChatBot\Contracts\VectorStoreInterface;

/**
 * Keeps vectors in PHP memory.
 *
 * Lost at the end of the request:
 * good for tests and scripts.
 */
final class InMemoryVectorStore implements VectorStoreInterface
{
    /** @var array<string, list<float>> Vectors by key. */
    private array $vectors = [];

    /**
     * Find saved vectors.
     *
     * @param  list<string>  $keys  Vector keys.
     * @return array<string, list<float>>
     */
    public function find(array $keys): array
    {
        return array_intersect_key($this->vectors, array_flip($keys));
    }

    /**
     * Save vectors, replacing same keys.
     *
     * @param  array<string, list<float>>  $vectors  Vectors by key.
     * @return void
     */
    public function save(array $vectors): void
    {
        foreach ($vectors as $key => $vector) {
            $this->vectors[(string) $key] = array_values($vector);
        }
    }

    /**
     * Remove every vector.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->vectors = [];
    }

    /**
     * Count saved vectors.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->vectors);
    }
}
