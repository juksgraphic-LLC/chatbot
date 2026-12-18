<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Contracts;

use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;

/**
 * Strategy: turn texts into vectors (embeddings).
 *
 * Texts with close meanings get close vectors.
 */
interface EmbedderInterface
{
    /**
     * Turn texts into vectors.
     *
     * @param  list<string>  $texts  Texts, not empty.
     * @return list<list<float>> One vector per text, same order.
     *
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     */
    public function embed(array $texts): array;

    /**
     * Name the model and settings.
     *
     * Used in cache keys: another name means new vectors.
     *
     * @return string Like "text-embedding-3-small".
     */
    public function name(): string;
}
