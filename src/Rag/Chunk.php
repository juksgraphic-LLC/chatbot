<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

/**
 * A small piece of a document.
 *
 * Search works on chunks, not whole files.
 */
final readonly class Chunk
{
    /**
     * Create a chunk.
     *
     * @param  string  $source  Document it comes from.
     * @param  int  $index  Position in the document, from 0.
     * @param  string  $text  Chunk text.
     */
    public function __construct(
        /** Document it comes from. */
        public string $source,
        /** Position in the document, from 0. */
        public int $index,
        /** Chunk text. */
        public string $text,
    ) {}

    /**
     * Get a unique id, like "faq.md#2".
     *
     * @return string
     */
    public function id(): string
    {
        return "{$this->source}#{$this->index}";
    }
}
