<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

use Juksgraphic\ChatBot\Contracts\RetrieverInterface;

/**
 * Keyword search with the BM25 formula.
 *
 * No external service: pure PHP.
 * A chunk scores higher when it contains
 * rare query words, many times.
 */
final class KeywordRetriever implements RetrieverInterface
{
    /** BM25: how fast repeated words stop counting. */
    public const float K1 = 1.2;

    /** BM25: how much long chunks are penalized. */
    public const float B = 0.75;

    /** @var list<Chunk> Indexed chunks. */
    private array $chunks = [];

    /** @var list<array<string, int>> Word counts per chunk. */
    private array $counts = [];

    /** @var list<int> Word total per chunk. */
    private array $lengths = [];

    /** @var array<string, int> Number of chunks containing each word. */
    private array $chunksWithWord = [];

    /** Average chunk length, in words. */
    private float $averageLength = 0.0;

    /**
     * Create a keyword retriever.
     *
     * @param  Tokenizer  $tokenizer  Turns text into words.
     */
    public function __construct(
        /** Turns text into words. */
        private readonly Tokenizer $tokenizer = new Tokenizer,
    ) {}

    /**
     * Index chunks, replacing any older index.
     *
     * @param  list<Chunk>  $chunks  Chunks to search in.
     * @return void
     */
    public function index(array $chunks): void
    {
        $this->chunks = array_values($chunks);
        $this->counts = [];
        $this->lengths = [];
        $this->chunksWithWord = [];

        foreach ($this->chunks as $chunk) {
            $words = $this->tokenizer->tokenize($chunk->text);
            $count = array_count_values($words);

            $this->counts[] = $count;
            $this->lengths[] = count($words);

            foreach (array_keys($count) as $word) {
                $this->chunksWithWord[$word] = ($this->chunksWithWord[$word] ?? 0) + 1;
            }
        }

        $this->averageLength = $this->lengths === [] ? 0.0 : array_sum($this->lengths) / count($this->lengths);
    }

    /**
     * Find the best chunks for a query.
     *
     * @param  string  $query  User question.
     * @param  int  $limit  Max results.
     * @return list<Source> Best first, score above 0 only.
     */
    public function retrieve(string $query, int $limit): array
    {
        $words = array_unique($this->tokenizer->tokenize($query));

        if ($words === [] || $this->chunks === [] || $limit < 1) {
            return [];
        }

        $scores = [];

        foreach ($this->chunks as $position => $chunk) {
            $score = $this->score($words, $position);

            if ($score > 0) {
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
     * Compute the BM25 score of one chunk.
     *
     * @param  array<int, string>  $words  Query words.
     * @param  int  $position  Chunk position.
     * @return float
     */
    private function score(array $words, int $position): float
    {
        $total = count($this->chunks);
        $length = $this->lengths[$position];
        $score = 0.0;

        foreach ($words as $word) {
            $frequency = $this->counts[$position][$word] ?? 0;

            if ($frequency === 0) {
                continue;
            }

            // Rare words weigh more (IDF)
            $withWord = $this->chunksWithWord[$word];
            $idf = log(1 + ($total - $withWord + 0.5) / ($withWord + 0.5));

            // Repeated words count less and less
            $norm = $frequency + self::K1 * (1 - self::B + self::B * $length / max($this->averageLength, 1));
            $score += $idf * ($frequency * (self::K1 + 1)) / $norm;
        }

        return $score;
    }
}
