<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag\Loaders;

use Juksgraphic\ChatBot\Contracts\DocumentLoaderInterface;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Document;

/**
 * Reads plain text and Markdown files.
 */
final readonly class TextLoader implements DocumentLoaderInterface
{
    /** @var list<string> Lowercase extensions this loader reads. */
    public array $extensions;

    /**
     * Create a text loader.
     *
     * @param  array<int, string>  $extensions  File extensions, without dot.
     */
    public function __construct(array $extensions = ['txt', 'text', 'md', 'markdown'])
    {
        $this->extensions = array_values(array_map(strtolower(...), $extensions));
    }

    /**
     * Tell if the extension is supported.
     *
     * @param  string  $path  File path.
     * @return bool
     */
    public function supports(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $this->extensions, true);
    }

    /**
     * Read the file as UTF-8 text.
     *
     * @param  string  $path  File path.
     * @return Document
     *
     * @throws DocumentLoadException When the file cannot be read.
     */
    public function load(string $path): Document
    {
        return new Document(basename($path), self::readUtf8($path));
    }

    /**
     * Read a file and fix its encoding.
     *
     * @param  string  $path  File path.
     * @return string UTF-8 text without BOM.
     *
     * @throws DocumentLoadException When the file cannot be read.
     */
    public static function readUtf8(string $path): string
    {
        $content = is_file($path) && is_readable($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw DocumentLoadException::unreadable($path);
        }

        // Remove the UTF-8 byte order mark
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        // Old Windows files are not UTF-8
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return str_replace(["\r\n", "\r"], "\n", $content);
    }
}
