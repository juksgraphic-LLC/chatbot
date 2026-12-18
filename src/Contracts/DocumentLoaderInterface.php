<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Document;

/**
 * Strategy: how a file type is read.
 */
interface DocumentLoaderInterface
{
    /**
     * Tell if this loader reads this file.
     *
     * @param  string  $path  File path.
     * @return bool
     */
    public function supports(string $path): bool;

    /**
     * Read the file into a document.
     *
     * @param  string  $path  File path.
     * @return Document
     *
     * @throws DocumentLoadException When the file cannot be read.
     */
    public function load(string $path): Document;
}
