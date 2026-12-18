<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag\Loaders;

use Juksgraphic\ChatBot\Contracts\DocumentLoaderInterface;
use Juksgraphic\ChatBot\Contracts\PdfExtractorInterface;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Document;

/**
 * Reads .pdf files that contain text.
 *
 * Not a default loader: add it with addLoader().
 * Scanned PDFs (images) need OCR first.
 */
final readonly class PdfLoader implements DocumentLoaderInterface
{
    /**
     * Create a PDF loader.
     *
     * @param  PdfExtractorInterface|null  $extractor  Text reader; null picks one.
     */
    public function __construct(
        /** Text reader; null picks one. */
        private ?PdfExtractorInterface $extractor = null,
    ) {}

    /**
     * Tell if the file is a PDF.
     *
     * @param  string  $path  File path.
     * @return bool
     */
    public function supports(string $path): bool
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf';
    }

    /**
     * Read the text of a PDF.
     *
     * @param  string  $path  File path.
     * @return Document
     *
     * @throws DocumentLoadException When no reader exists or no text is found.
     */
    public function load(string $path): Document
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw DocumentLoadException::unreadable($path);
        }

        $text = self::clean(($this->extractor ?? self::pickExtractor($path))->extract($path));

        if ($text === '') {
            throw DocumentLoadException::pdfFailed($path, 'no text found (a scanned PDF needs OCR)');
        }

        return new Document(basename($path), $text);
    }

    /**
     * Choose an installed reader.
     *
     * smalot/pdfparser first, then pdftotext.
     *
     * @param  string  $path  File path, for the error.
     * @return PdfExtractorInterface
     *
     * @throws DocumentLoadException When none is installed.
     */
    public static function pickExtractor(string $path = ''): PdfExtractorInterface
    {
        return match (true) {
            PdfParserExtractor::isAvailable() => new PdfParserExtractor,
            PdftotextExtractor::isAvailable() => new PdftotextExtractor,
            default => throw DocumentLoadException::noPdfReader($path),
        };
    }

    /**
     * Clean extracted text.
     *
     * Fixes spaces and line ends, keeps paragraphs.
     *
     * @param  string  $text  Raw PDF text.
     * @return string
     */
    public static function clean(string $text): string
    {
        // Broken UTF-8 would empty the regex results
        $text = mb_scrub($text, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\u{00A0}", "\t"], ["\n", "\n", ' ', ' '], $text);

        // Control characters, except new lines
        $text = (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $text);
        $text = (string) preg_replace('/ {2,}/', ' ', $text);
        $lines = array_map(trim(...), explode("\n", $text));

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }
}
