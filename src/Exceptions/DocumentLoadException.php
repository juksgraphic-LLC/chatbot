<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Exceptions;

/**
 * Thrown when a knowledge file cannot be used.
 */
final class DocumentLoadException extends ChatBotException
{
    /**
     * Create an error for a missing path.
     *
     * @param  string  $path  File or folder path.
     * @return self
     */
    public static function notFound(string $path): self
    {
        return new self("The file or folder \"{$path}\" does not exist.");
    }

    /**
     * Create an error for an unknown file type.
     *
     * @param  string  $path  File path.
     * @return self
     */
    public static function unsupported(string $path): self
    {
        return new self("No loader supports the file \"{$path}\".");
    }

    /**
     * Create an error for an unreadable file.
     *
     * @param  string  $path  File path.
     * @return self
     */
    public static function unreadable(string $path): self
    {
        return new self("The file \"{$path}\" cannot be read.");
    }

    /**
     * Create an error for a missing PDF reader.
     *
     * @param  string  $path  File path.
     * @return self
     */
    public static function noPdfReader(string $path): self
    {
        return new self("Cannot read \"{$path}\": run \"composer require smalot/pdfparser\" or install pdftotext (poppler-utils).");
    }

    /**
     * Create an error for a PDF that gives no text.
     *
     * @param  string  $path  File path.
     * @param  string  $reason  What went wrong.
     * @return self
     */
    public static function pdfFailed(string $path, string $reason): self
    {
        return new self("The PDF \"{$path}\" cannot be read: {$reason}.");
    }

    /**
     * Create an error for a broken JSON file.
     *
     * @param  string  $path  File path.
     * @param  string  $reason  JSON error text.
     * @return self
     */
    public static function invalidJson(string $path, string $reason): self
    {
        return new self("The file \"{$path}\" is not valid JSON: {$reason}.");
    }
}
