<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

use Juksgraphic\ChatBot\Contracts\ChunkerInterface;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * Cuts documents by paragraphs, then sentences.
 *
 * Paragraphs are packed into chunks of about
 * maxChars. Each chunk keeps its Markdown title
 * and a small overlap with the previous one.
 */
final readonly class ParagraphChunker implements ChunkerInterface
{
    /**
     * Create a chunker.
     *
     * @param  int  $maxChars  Target chunk size, at least 100.
     * @param  int  $overlap  Characters repeated from the previous chunk.
     *
     * @throws ConfigurationException When sizes are invalid.
     */
    public function __construct(
        /** Target chunk size, at least 100. */
        public int $maxChars = 1000,
        /** Characters repeated from the previous chunk. */
        public int $overlap = 100,
    ) {
        if ($maxChars < 100) {
            throw ConfigurationException::outOfRange('maxChars', $maxChars, 100, PHP_INT_MAX);
        }

        if ($overlap < 0 || $overlap > intdiv($maxChars, 2)) {
            throw ConfigurationException::outOfRange('overlap', $overlap, 0, intdiv($maxChars, 2));
        }
    }

    /**
     * Cut a document into chunks.
     *
     * @param  Document  $document  Document to cut.
     * @return list<Chunk> Chunks in reading order.
     */
    public function chunk(Document $document): array
    {
        $texts = [];
        $current = '';
        $heading = '';

        // False while only titles or overlap
        $hasBody = false;

        foreach ($this->pieces($document->content) as $piece) {
            $isHeading = $this->isHeading($piece);

            if ($isHeading) {
                $heading = $piece;
            }

            // Close the chunk when the piece overflows
            if ($current !== '' && mb_strlen($current) + mb_strlen($piece) + 2 > $this->maxChars) {
                if ($hasBody) {
                    $texts[] = $current;
                }

                $current = $this->startChunk($heading, $piece, $hasBody ? $current : '');
                $hasBody = false;
            }

            $current = $current === '' ? $piece : "{$current}\n\n{$piece}";
            $hasBody = $hasBody || ! $isHeading;
        }

        if ($hasBody) {
            $texts[] = $current;
        }

        return array_map(
            fn (string $text, int $index) => new Chunk($document->source, $index, $text),
            $texts,
            array_keys($texts),
        );
    }

    /**
     * Split text into paragraphs, then sentences.
     *
     * @param  string  $content  Document text.
     * @return list<string> Pieces shorter than maxChars.
     */
    private function pieces(string $content): array
    {
        $pieces = [];

        foreach (preg_split('/\n\s*\n/u', $content) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            // A heading line followed by text: split them
            if ($this->isHeading($paragraph) && str_contains($paragraph, "\n")) {
                [$title, $rest] = explode("\n", $paragraph, 2);
                array_push($pieces, trim($title), ...$this->fit(trim($rest)));

                continue;
            }

            array_push($pieces, ...$this->fit($paragraph));
        }

        return $pieces;
    }

    /**
     * Make a paragraph fit into maxChars.
     *
     * @param  string  $paragraph  Paragraph text.
     * @return list<string>
     */
    private function fit(string $paragraph): array
    {
        if (mb_strlen($paragraph) <= $this->maxChars) {
            return [$paragraph];
        }

        $parts = [];
        $current = '';

        foreach (preg_split('/(?<=[.!?…])\s+/u', $paragraph) ?: [] as $sentence) {
            foreach ($this->splitWords($sentence) as $part) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($part) + 1 > $this->maxChars) {
                    $parts[] = $current;
                    $current = '';
                }

                $current = $current === '' ? $part : "{$current} {$part}";
            }
        }

        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    /**
     * Cut a very long sentence on spaces.
     *
     * @param  string  $sentence  Sentence text.
     * @return list<string>
     */
    private function splitWords(string $sentence): array
    {
        if (mb_strlen($sentence) <= $this->maxChars) {
            return [$sentence];
        }

        $parts = [];
        $current = '';

        foreach (preg_split('/\s+/u', $sentence) ?: [] as $word) {
            // A single huge word is cut hard
            foreach (mb_str_split($word, $this->maxChars) as $slice) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($slice) + 1 > $this->maxChars) {
                    $parts[] = $current;
                    $current = '';
                }

                $current = $current === '' ? $slice : "{$current} {$slice}";
            }
        }

        return $current === '' ? $parts : [...$parts, $current];
    }

    /**
     * Start a new chunk with title and overlap.
     *
     * @param  string  $heading  Latest Markdown title.
     * @param  string  $piece  Piece that starts the chunk.
     * @param  string  $previous  Text of the previous chunk.
     * @return string Start text, may be empty.
     */
    private function startChunk(string $heading, string $piece, string $previous): string
    {
        // A new title starts a fresh section
        if ($piece === $heading) {
            return '';
        }

        $start = $heading !== '' ? $heading : '';
        $tail = $this->tail($previous);

        if ($tail !== '') {
            $start = $start === '' ? "…{$tail}" : "{$start}\n\n…{$tail}";
        }

        return $start;
    }

    /**
     * Get the end of a text, on a word boundary.
     *
     * @param  string  $text  Previous chunk text.
     * @return string Up to overlap characters.
     */
    private function tail(string $text): string
    {
        if ($this->overlap === 0) {
            return '';
        }

        $tail = mb_substr($text, -$this->overlap);
        $space = mb_strpos($tail, ' ');

        // Drop the first cut word
        return trim($space === false ? $tail : mb_substr($tail, $space + 1));
    }

    /**
     * Tell if a piece is a Markdown title.
     *
     * @param  string  $piece  Text to check.
     * @return bool
     */
    private function isHeading(string $piece): bool
    {
        return preg_match('/^#{1,6}\s+\S/u', $piece) === 1;
    }
}
