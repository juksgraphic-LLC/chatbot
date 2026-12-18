<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Embeddings;

use Juksgraphic\ChatBot\Contracts\EmbedderInterface;
use Juksgraphic\ChatBot\Contracts\RetrieverInterface;
use Juksgraphic\ChatBot\Contracts\SearchableVectorStoreInterface;
use Juksgraphic\ChatBot\Contracts\VectorStoreInterface;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Exceptions\EmbeddingException;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\Source;

/**
 * Finds chunks by meaning, with embeddings.
 *
 * Chunk vectors are cached in the store:
 * only new or changed chunks call the API.
 * Each question costs one small API call.
 * A searchable store (pgvector) ranks in the
 * database; others are ranked in PHP.
 */
final class EmbeddingRetriever implements RetrieverInterface
{
    /** Default lowest cosine kept. */
    public const float DEFAULT_MIN_SCORE = 0.3;

    /** @var list<Chunk> Indexed chunks. */
    private array $chunks = [];

    /** @var list<list<float>> Normalized vector per chunk (PHP ranking only). */
    private array $vectors = [];

    /** @var list<string> Cache key per chunk. */
    private array $keys = [];

    /**
     * Create an embedding retriever.
     *
     * @param  EmbedderInterface  $embedder  Turns texts into vectors.
     * @param  VectorStoreInterface  $store  Cache of chunk vectors.
     * @param  float  $minScore  Lowest cosine kept (-1 to 1).
     *
     * @throws ConfigurationException When minScore is out of range.
     */
    public function __construct(
        /** Turns texts into vectors. */
        private readonly EmbedderInterface $embedder,
        /** Cache of chunk vectors. */
        private readonly VectorStoreInterface $store = new InMemoryVectorStore,
        /** Lowest cosine kept. */
        public readonly float $minScore = self::DEFAULT_MIN_SCORE,
    ) {
        if ($minScore < -1 || $minScore > 1) {
            throw ConfigurationException::outOfRange('minScore', $minScore, -1, 1);
        }
    }

    /**
     * Get or compute the vector of each chunk.
     *
     * @param  list<Chunk>  $chunks  Chunks to index.
     * @return void
     *
     * @throws ApiException When the embeddings API fails.
     * @throws ConnectionException When the API cannot be reached.
     * @throws StorageException When the store fails.
     * @throws EmbeddingException When a vector is empty.
     */
    public function index(array $chunks): void
    {
        $this->chunks = array_values($chunks);
        $this->keys = $keys = array_map(fn (Chunk $chunk) => $this->key($chunk->text), $this->chunks);
        $unique = array_values(array_unique($keys));

        // Database ranking: only check which keys exist
        if ($this->store instanceof SearchableVectorStoreInterface) {
            $this->vectors = [];
            $missing = array_values(array_diff($unique, $unique === [] ? [] : $this->store->existing($unique)));
            $texts = array_map(fn (string $key) => $this->chunks[array_search($key, $keys, true)]->text, $missing);

            if ($missing !== []) {
                $this->store->save(array_combine($missing, $this->embedMany($texts)));
            }

            return;
        }

        $found = $unique === [] ? [] : $this->store->find($unique);

        // Same text once, even in two files
        $missing = [];

        foreach ($this->chunks as $position => $chunk) {
            if (! isset($found[$keys[$position]])) {
                $missing[$keys[$position]] = $chunk->text;
            }
        }

        if ($missing !== []) {
            $new = $this->embedMany(array_values($missing));
            $new = array_combine(array_keys($missing), $new);
            $this->store->save($new);
            $found += $new;
        }

        $this->vectors = array_map(fn (string $key) => Vector::normalize($found[$key]), $keys);
    }

    /**
     * Find the chunks closest to the question.
     *
     * @param  string  $query  User question.
     * @param  int  $limit  Max results.
     * @return list<Source> Best first, cosine >= minScore only.
     *
     * @throws ApiException When the embeddings API fails.
     * @throws ConnectionException When the API cannot be reached.
     * @throws EmbeddingException When vector sizes differ.
     */
    public function retrieve(string $query, int $limit): array
    {
        if ($this->chunks === [] || $limit < 1 || trim($query) === '') {
            return [];
        }

        $question = Vector::normalize($this->embedMany([$query])[0]);

        if ($this->store instanceof SearchableVectorStoreInterface) {
            return $this->fromStore($question, $limit);
        }

        $scores = [];

        foreach ($this->vectors as $position => $vector) {
            $score = Vector::dot($question, $vector);

            if ($score >= $this->minScore) {
                $scores[$position] = $score;
            }
        }

        arsort($scores);

        return array_map(
            fn (int $position) => Source::fromChunk($this->chunks[$position], $scores[$position]),
            array_slice(array_keys($scores), 0, $limit),
        );
    }

    /**
     * Let the store rank, then map keys to chunks.
     *
     * @param  list<float>  $question  Normalized question vector.
     * @param  int  $limit  Max results.
     * @return list<Source>
     */
    private function fromStore(array $question, int $limit): array
    {
        /** @var SearchableVectorStoreInterface $store */
        $store = $this->store;
        $scores = $store->search($question, array_values(array_unique($this->keys)), $limit, $this->minScore);
        $sources = [];

        foreach ($scores as $key => $score) {
            // Same text in two files: both are sources
            foreach (array_keys($this->keys, (string) $key, true) as $position) {
                $sources[] = Source::fromChunk($this->chunks[$position], $score);
            }
        }

        return array_slice($sources, 0, $limit);
    }

    /**
     * Build the cache key of a text.
     *
     * Model name + text: another model or a
     * changed text gets a new vector.
     *
     * @param  string  $text  Chunk text.
     * @return string 64 hex characters.
     */
    public function key(string $text): string
    {
        return hash('sha256', $this->embedder->name()."\n".$text);
    }

    /**
     * Embed texts and check the count.
     *
     * @param  list<string>  $texts  Texts to embed.
     * @return list<list<float>>
     *
     * @throws ApiException When the count is wrong.
     */
    private function embedMany(array $texts): array
    {
        $vectors = array_values($this->embedder->embed($texts));

        if (count($vectors) !== count($texts)) {
            throw ApiException::invalidResponse('expected '.count($texts).' embeddings, got '.count($vectors));
        }

        return $vectors;
    }
}
