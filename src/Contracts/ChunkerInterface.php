<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\Document;

/**
 * Strategy: how a document is cut into chunks.
 */
interface ChunkerInterface
{
    /**
     * Cut a document into chunks.
     *
     * @param  Document  $document  Document to cut.
     * @return list<Chunk> Chunks in reading order.
     */
    public function chunk(Document $document): array;
}
