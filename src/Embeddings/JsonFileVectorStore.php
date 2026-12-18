<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Embeddings;

use Juksgraphic\ChatBot\Contracts\VectorStoreInterface;
use Juksgraphic\ChatBot\Exceptions\StorageException;

/**
 * Keeps vectors in one JSON file.
 *
 * Simple, no database. Good up to a few
 * thousand chunks. File locks keep parallel
 * requests from losing vectors.
 */
final class JsonFileVectorStore implements VectorStoreInterface
{
    /** File format version. */
    public const int VERSION = 1;

    /** @var array<string, string>|null Packed vectors, null before loading. */
    private ?array $packed = null;

    /**
     * Create a file store.
     *
     * @param  string  $path  JSON file, created on first save.
     *
     * @throws StorageException When the folder does not exist.
     */
    public function __construct(
        /** JSON file, created on first save. */
        public readonly string $path,
    ) {
        if (! is_dir(dirname($path))) {
            throw StorageException::fileFailed('use the folder of', $path);
        }
    }

    /**
     * Find saved vectors.
     *
     * @param  list<string>  $keys  Vector keys.
     * @return array<string, list<float>>
     *
     * @throws StorageException When the file is damaged.
     */
    public function find(array $keys): array
    {
        $found = [];

        foreach (array_intersect_key($this->packed(), array_flip($keys)) as $key => $packed) {
            $found[$key] = Vector::unpack($packed) ?? throw StorageException::invalidFile($this->path, 'base64 vectors');
        }

        return $found;
    }

    /**
     * Save vectors, merged with the file.
     *
     * @param  array<string, list<float>>  $vectors  Vectors by key.
     * @return void
     *
     * @throws StorageException When the file cannot be written.
     */
    public function save(array $vectors): void
    {
        if ($vectors === []) {
            return;
        }

        $this->write(function (array $packed) use ($vectors): array {
            foreach ($vectors as $key => $vector) {
                $packed[(string) $key] = Vector::pack($vector);
            }

            return $packed;
        });
    }

    /**
     * Remove every vector.
     *
     * @return void
     *
     * @throws StorageException When the file cannot be written.
     */
    public function clear(): void
    {
        $this->write(fn (array $packed): array => []);
    }

    /**
     * Count saved vectors.
     *
     * @return int
     *
     * @throws StorageException When the file is damaged.
     */
    public function count(): int
    {
        return count($this->packed());
    }

    /**
     * Load the file once.
     *
     * @return array<string, string>
     *
     * @throws StorageException When the file is damaged.
     */
    private function packed(): array
    {
        if ($this->packed !== null) {
            return $this->packed;
        }

        if (! is_file($this->path)) {
            return $this->packed = [];
        }

        $handle = @fopen($this->path, 'r') ?: throw StorageException::fileFailed('read', $this->path);
        flock($handle, LOCK_SH);
        $json = stream_get_contents($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $this->packed = $this->decode((string) $json);
    }

    /**
     * Change the file under an exclusive lock.
     *
     * Reads the file again first, so vectors
     * saved by another request are kept.
     *
     * @param  callable(array<string, string>): array<string, string>  $change  Gets and returns packed vectors.
     * @return void
     *
     * @throws StorageException When the file cannot be written.
     */
    private function write(callable $change): void
    {
        $handle = @fopen($this->path, 'c+') ?: throw StorageException::fileFailed('write', $this->path);

        try {
            flock($handle, LOCK_EX);
            $packed = $change($this->decode((string) stream_get_contents($handle)));

            $json = json_encode(['version' => self::VERSION, 'vectors' => (object) $packed], JSON_UNESCAPED_SLASHES);

            if (! ftruncate($handle, 0) || ! rewind($handle) || fwrite($handle, (string) $json) === false) {
                throw StorageException::fileFailed('write', $this->path);
            }

            fflush($handle);
            $this->packed = $packed;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Read the JSON content.
     *
     * @param  string  $json  File content, empty for a new file.
     * @return array<string, string>
     *
     * @throws StorageException When the content is not a vector file.
     */
    private function decode(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }

        $data = json_decode($json, true);
        $vectors = is_array($data) ? ($data['vectors'] ?? null) : null;

        if (! is_array($vectors) || array_filter($vectors, fn (mixed $value) => ! is_string($value)) !== []) {
            throw StorageException::invalidFile($this->path, 'a JSON vector file');
        }

        return $vectors;
    }
}
