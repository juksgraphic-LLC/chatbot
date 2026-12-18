<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

/**
 * A chunk found for a question, with its score.
 */
final readonly class Source
{
    /** Max characters in the exported excerpt. */
    public const int EXCERPT_LENGTH = 200;

    /**
     * Create a source.
     *
     * @param  string  $file  Document name.
     * @param  int  $chunkIndex  Chunk position in the document.
     * @param  string  $text  Chunk text sent to the model.
     * @param  float  $score  Relevance, higher is better.
     */
    public function __construct(
        /** Document name. */
        public string $file,
        /** Chunk position in the document. */
        public int $chunkIndex,
        /** Chunk text sent to the model. */
        public string $text,
        /** Relevance, higher is better. */
        public float $score,
    ) {}

    /**
     * Create a source from a chunk.
     *
     * @param  Chunk  $chunk  Found chunk.
     * @param  float  $score  Relevance score.
     * @return self
     */
    public static function fromChunk(Chunk $chunk, float $score): self
    {
        return new self($chunk->source, $chunk->index, $chunk->text, $score);
    }

    /**
     * Rebuild a source from toArray() data.
     *
     * @param  array<string, mixed>  $data  Data from toArray().
     * @return self The excerpt becomes the text.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['file'] ?? ''),
            (int) ($data['chunk'] ?? 0),
            (string) ($data['excerpt'] ?? ''),
            (float) ($data['score'] ?? 0),
        );
    }

    /**
     * Get a short excerpt for display.
     *
     * @return string
     */
    public function excerpt(): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->text));

        return mb_strlen($text) > self::EXCERPT_LENGTH
            ? rtrim(mb_substr($text, 0, self::EXCERPT_LENGTH - 1)).'…'
            : $text;
    }

    /**
     * Export the source as an array.
     *
     * @return array{file: string, chunk: int, excerpt: string, score: float}
     */
    public function toArray(): array
    {
        return [
            'file' => $this->file,
            'chunk' => $this->chunkIndex,
            'excerpt' => $this->excerpt(),
            'score' => round($this->score, 4),
        ];
    }
}
