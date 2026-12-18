<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

use Juksgraphic\ChatBot\Contracts\IndexCacheInterface;
use Juksgraphic\ChatBot\Exceptions\StorageException;

/**
 * Keeps chunks in JSON files on disk.
 *
 * One file per fingerprint: "chunks-<key>.json".
 * A damaged file counts as missing.
 */
final readonly class FileIndexCache implements IndexCacheInterface
{
    /** Start of every cache file name. */
    public const string FILE_PREFIX = 'chunks-';

    /**
     * Create a file cache.
     *
     * @param  string  $directory  Existing writable folder.
     *
     * @throws StorageException When the folder does not exist.
     */
    public function __construct(
        /** Existing writable folder. */
        public string $directory,
    ) {
        if (! is_dir($directory)) {
            throw StorageException::fileFailed('use the folder', $directory);
        }
    }

    /**
     * Read the chunks of a key.
     *
     * @param  string  $key  Fingerprint.
     * @return list<Chunk>|null
     */
    public function get(string $key): ?array
    {
        $path = $this->path($key);

        // A missing file is a normal cache miss
        $json = is_file($path) ? @file_get_contents($path) : false;
        $rows = $json === false ? null : json_decode($json, true);

        if (! is_array($rows)) {
            return null;
        }

        $chunks = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['source'] ?? null) || ! is_int($row['index'] ?? null) || ! is_string($row['text'] ?? null)) {
                return null;
            }

            $chunks[] = new Chunk($row['source'], $row['index'], $row['text']);
        }

        return $chunks;
    }

    /**
     * Write the chunks of a key.
     *
     * Writes a temp file, then renames it:
     * readers never see half a file.
     *
     * @param  string  $key  Fingerprint.
     * @param  list<Chunk>  $chunks  Chunks to keep.
     * @return void
     *
     * @throws StorageException When the file cannot be written.
     */
    public function set(string $key, array $chunks): void
    {
        $rows = array_map(fn (Chunk $chunk) => ['source' => $chunk->source, 'index' => $chunk->index, 'text' => $chunk->text], array_values($chunks));
        $temp = $this->path($key).'.'.bin2hex(random_bytes(4)).'.tmp';

        if (@file_put_contents($temp, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false || ! @rename($temp, $this->path($key))) {
            @unlink($temp);

            throw StorageException::fileFailed('write', $this->path($key));
        }
    }

    /**
     * Delete every cache file of this folder.
     *
     * @return void
     */
    public function clear(): void
    {
        foreach (glob($this->directory.'/'.self::FILE_PREFIX.'*.json') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * Build the file path of a key.
     *
     * @param  string  $key  Fingerprint.
     * @return string
     */
    private function path(string $key): string
    {
        // Keys are hashes, but stay safe
        return rtrim($this->directory, '/\\').'/'.self::FILE_PREFIX.preg_replace('/[^A-Za-z0-9_-]/', '', $key).'.json';
    }
}
