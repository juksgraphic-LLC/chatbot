<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Exceptions\StorageException;

/**
 * Strategy: a vector store that searches itself.
 *
 * Vectors stay in the database: PHP never
 * loads them, only the best keys come back.
 */
interface SearchableVectorStoreInterface extends VectorStoreInterface
{
    /**
     * Tell which keys are saved.
     *
     * @param  list<string>  $keys  Keys to check.
     * @return list<string> Keys found.
     *
     * @throws StorageException When the query fails.
     */
    public function existing(array $keys): array;

    /**
     * Find the closest vectors among some keys.
     *
     * @param  list<float>  $vector  Question vector.
     * @param  list<string>  $keys  Keys allowed in the results.
     * @param  int  $limit  Max results.
     * @param  float  $minScore  Lowest cosine kept.
     * @return array<string, float> Cosine by key, best first.
     *
     * @throws StorageException When the query fails.
     */
    public function search(array $vector, array $keys, int $limit, float $minScore): array;
}
