<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Exceptions;

/**
 * Thrown when vectors cannot be compared.
 */
final class EmbeddingException extends ChatBotException
{
    /**
     * Create an error for vectors of different sizes.
     *
     * @param  int  $expected  Size of the first vector.
     * @param  int  $given  Size of the second vector.
     * @return self
     */
    public static function dimensionMismatch(int $expected, int $given): self
    {
        return new self("Vectors have different sizes: {$expected} and {$given}. Did the embedding model change?");
    }

    /**
     * Create an error for an empty vector.
     *
     * @return self
     */
    public static function emptyVector(): self
    {
        return new self('A vector cannot be empty.');
    }
}
