<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag\Loaders;

use Juksgraphic\ChatBot\Contracts\PdfExtractorInterface;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Reads PDF text in pure PHP.
 *
 * Needs "composer require smalot/pdfparser".
 */
final readonly class PdfParserExtractor implements PdfExtractorInterface
{
    /**
     * Tell if smalot/pdfparser is installed.
     *
     * @return bool
     */
    public static function isAvailable(): bool
    {
        return class_exists(Parser::class);
    }

    /**
     * Get the text of each page.
     *
     * @param  string  $path  PDF file path.
     * @return string Pages split by a blank line.
     *
     * @throws DocumentLoadException When the package is missing or the PDF is broken.
     */
    public function extract(string $path): string
    {
        if (! self::isAvailable()) {
            throw DocumentLoadException::noPdfReader($path);
        }

        try {
            $pages = (new Parser)->parseFile($path)->getPages();
        } catch (Throwable $error) {
            throw DocumentLoadException::pdfFailed($path, $error->getMessage());
        }

        return implode("\n\n", array_map(fn ($page) => $page->getText(), $pages));
    }
}
