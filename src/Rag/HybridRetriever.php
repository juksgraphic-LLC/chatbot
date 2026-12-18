<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

use Juksgraphic\ChatBot\Contracts\RetrieverInterface;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * Mixes several retrievers into one ranking.
 *
 * Uses Reciprocal Rank Fusion: each retriever
 * gives 1 / (k + rank) to its results.
 * Keywords find exact names, embeddings find
 * meaning: together they miss less.
 */
final readonly class HybridRetriever implements RetrieverInterface
{
    /** Usual RRF constant. */
    public const int DEFAULT_K = 60;

    /** @var list<RetrieverInterface> Retrievers to mix. */
    public array $retrievers;

    /**
     * Create a hybrid retriever.
     *
     * @param  array<int, RetrieverInterface>  $retrievers  Retrievers to mix, like keywords + embeddings.
     * @param  int  $k  RRF constant, higher = flatter ranks.
     *
     * @throws ConfigurationException When no retriever is given or k < 1.
     */
    public function __construct(
        array $retrievers,
        /** RRF constant. */
        public int $k = self::DEFAULT_K,
    ) {
        if ($retrievers === []) {
            throw ConfigurationException::emptyValue('retrievers');
        }

        if ($k < 1) {
            throw ConfigurationException::outOfRange('k', $k, 1, PHP_INT_MAX);
        }

        $this->retrievers = array_values($retrievers);
    }

    /**
     * Index the chunks in every retriever.
     *
     * @param  list<Chunk>  $chunks  Chunks to index.
     * @return void
     */
    public function index(array $chunks): void
    {
        foreach ($this->retrievers as $retriever) {
            $retriever->index($chunks);
        }
    }

    /**
     * Ask every retriever, then mix the ranks.
     *
     * @param  string  $query  User question.
     * @param  int  $limit  Max results.
     * @return list<Source> Best first; score is the RRF score.
     */
    public function retrieve(string $query, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }

        // Look deeper than the limit before mixing
        $depth = max($limit * 3, 10);
        $scores = [];
        $sources = [];

        foreach ($this->retrievers as $retriever) {
            foreach (array_values($retriever->retrieve($query, $depth)) as $rank => $source) {
                $id = $source->file.'#'.$source->chunkIndex;
                $scores[$id] = ($scores[$id] ?? 0.0) + 1 / ($this->k + $rank + 1);
                $sources[$id] ??= $source;
            }
        }

        arsort($scores);

        return array_map(
            fn (string $id) => new Source($sources[$id]->file, $sources[$id]->chunkIndex, $sources[$id]->text, $scores[$id]),
            array_slice(array_map(strval(...), array_keys($scores)), 0, $limit),
        );
    }
}
