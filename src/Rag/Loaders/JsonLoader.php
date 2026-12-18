<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag\Loaders;

use JsonException;
use Juksgraphic\ChatBot\Contracts\DocumentLoaderInterface;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Document;

/**
 * Reads JSON files as "key: value" lines.
 *
 * Each item of a top-level list becomes
 * one paragraph, so FAQ entries stay together.
 */
final readonly class JsonLoader implements DocumentLoaderInterface
{
    /**
     * Tell if the file is a .json file.
     *
     * @param  string  $path  File path.
     * @return bool
     */
    public function supports(string $path): bool
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'json';
    }

    /**
     * Read the JSON file into text.
     *
     * @param  string  $path  File path.
     * @return Document
     *
     * @throws DocumentLoadException When the file is unreadable or invalid.
     */
    public function load(string $path): Document
    {
        try {
            $data = json_decode(TextLoader::readUtf8($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw DocumentLoadException::invalidJson($path, $error->getMessage());
        }

        return new Document(basename($path), $this->toText($data));
    }

    /**
     * Turn decoded JSON into paragraphs.
     *
     * @param  mixed  $data  Decoded JSON.
     * @return string
     */
    private function toText(mixed $data): string
    {
        if (! is_array($data)) {
            return (string) $this->scalar($data);
        }

        // A list: one paragraph per item
        if (array_is_list($data)) {
            $paragraphs = array_map(fn (mixed $item) => implode("\n", $this->lines($item)), $data);

            return implode("\n\n", array_filter($paragraphs, fn (string $text) => $text !== ''));
        }

        return implode("\n", $this->lines($data));
    }

    /**
     * Flatten a value into "key: value" lines.
     *
     * @param  mixed  $value  Value to flatten.
     * @param  string  $prefix  Parent key path.
     * @return list<string>
     */
    private function lines(mixed $value, string $prefix = ''): array
    {
        if (! is_array($value)) {
            $text = $this->scalar($value);

            if ($text === '') {
                return [];
            }

            return [$prefix === '' ? $text : "{$prefix}: {$text}"];
        }

        // A list of plain values: one line
        if (array_is_list($value) && array_filter($value, is_array(...)) === []) {
            $items = array_filter(array_map($this->scalar(...), $value), fn (string $item) => $item !== '');

            return $this->lines(implode(', ', $items), $prefix);
        }

        $lines = [];

        foreach ($value as $key => $child) {
            // Lists keep the parent key
            $path = is_int($key) ? $prefix : ($prefix === '' ? (string) $key : "{$prefix}.{$key}");
            array_push($lines, ...$this->lines($child, $path));
        }

        return $lines;
    }

    /**
     * Turn a scalar into text.
     *
     * @param  mixed  $value  Scalar or null.
     * @return string
     */
    private function scalar(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'yes' : 'no',
            default => trim((string) $value),
        };
    }
}
