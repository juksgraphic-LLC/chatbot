<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

/**
 * Full text of one knowledge file.
 */
final readonly class Document
{
    /**
     * Create a document.
     *
     * @param  string  $source  File name or label, shown in answers.
     * @param  string  $content  Full text.
     */
    public function __construct(
        /** File name or label, shown in answers. */
        public string $source,
        /** Full text. */
        public string $content,
    ) {}
}
