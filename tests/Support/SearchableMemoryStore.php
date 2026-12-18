<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Tests\Support;

use Juksgraphic\ChatBot\Contracts\SearchableVectorStoreInterface;
use Juksgraphic\ChatBot\Embeddings\InMemoryVectorStore;
use Juksgraphic\ChatBot\Embeddings\Vector;

/**
 * Searchable store for tests: acts like pgvector.
 *
 * Records calls, so tests can check that
 * vectors are never loaded into PHP.
 */
final class SearchableMemoryStore implements SearchableVectorStoreInterface
{
    /** @var list<string> Called method names. */
    public array $calls = [];

    /** Real storage. */
    private InMemoryVectorStore $memory;

    /**
     * Create an empty store.
     */
    public function __construct()
    {
        $this->memory = new InMemoryVectorStore;
    }

    /**
     * Tell which keys are saved.
     *
     * @param  list<string>  $keys  Keys to check.
     * @return list<string>
     */
    public function existing(array $keys): array
    {
        $this->calls[] = 'existing';

        return array_keys($this->memory->find($keys));
    }

    /**
     * Rank saved vectors by cosine.
     *
     * @param  list<float>  $vector  Question vector.
     * @param  list<string>  $keys  Allowed keys.
     * @param  int  $limit  Max results.
     * @param  float  $minScore  Lowest cosine kept.
     * @return array<string, float>
     */
    public function search(array $vector, array $keys, int $limit, float $minScore): array
    {
        $this->calls[] = 'search';
        $scores = [];

        foreach ($this->memory->find($keys) as $key => $saved) {
            $score = Vector::cosine($vector, $saved);

            if ($score >= $minScore) {
                $scores[$key] = $score;
            }
        }

        arsort($scores);

        return array_slice($scores, 0, $limit, true);
    }

    /**
     * Find saved vectors.
     *
     * @param  list<string>  $keys  Vector keys.
     * @return array<string, list<float>>
     */
    public function find(array $keys): array
    {
        $this->calls[] = 'find';

        return $this->memory->find($keys);
    }

    /**
     * Save vectors.
     *
     * @param  array<string, list<float>>  $vectors  Vectors by key.
     * @return void
     */
    public function save(array $vectors): void
    {
        $this->calls[] = 'save';
        $this->memory->save($vectors);
    }

    /**
     * Remove every vector.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->memory->clear();
    }

    /**
     * Count saved vectors.
     *
     * @return int
     */
    public function count(): int
    {
        return $this->memory->count();
    }
}
