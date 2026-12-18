<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\Source;

/**
 * Strategy: how relevant chunks are found.
 */
interface RetrieverInterface
{
    /**
     * Index chunks, replacing any older index.
     *
     * @param  list<Chunk>  $chunks  Chunks to search in.
     * @return void
     */
    public function index(array $chunks): void;

    /**
     * Find the best chunks for a query.
     *
     * @param  string  $query  User question.
     * @param  int  $limit  Max results.
     * @return list<Source> Best first, only relevant ones.
     */
    public function retrieve(string $query, int $limit): array;
}
