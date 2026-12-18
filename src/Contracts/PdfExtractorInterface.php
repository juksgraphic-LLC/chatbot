<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;

/**
 * Strategy: how text is taken out of a PDF.
 */
interface PdfExtractorInterface
{
    /**
     * Get the text of a PDF file.
     *
     * @param  string  $path  PDF file path.
     * @return string Raw text, pages split by a blank line.
     *
     * @throws DocumentLoadException When the PDF cannot be read.
     */
    public function extract(string $path): string;
}
