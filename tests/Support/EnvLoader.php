<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Tests\Support;

/**
 * Tiny ".env" reader for examples and tests.
 *
 * Not part of the library: apps give keys themselves.
 */
final class EnvLoader
{
    /**
     * Load variables from a ".env" file.
     *
     * Missing file is ignored. Existing variables win.
     *
     * @param  string  $path  Path to the ".env" file.
     * @return array<string, string> Variables that were set.
     */
    public static function load(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $loaded = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $pair = self::parseLine($line);

            if ($pair === null) {
                continue;
            }

            [$name, $value] = $pair;

            // Real environment always wins
            if (getenv($name) !== false) {
                continue;
            }

            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            $loaded[$name] = $value;
        }

        return $loaded;
    }

    /**
     * Read one "NAME=value" line.
     *
     * @param  string  $line  Raw line from the file.
     * @return array{0: string, 1: string}|null Name and value, or null.
     */
    private static function parseLine(string $line): ?array
    {
        $line = trim($line);

        // Skip blanks, comments and bad lines
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            return null;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim(preg_replace('/^export\s+/', '', trim($name)) ?? '');
        $value = trim($value);

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            return null;
        }

        // Remove matching quotes around the value
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            $value = substr($value, 1, -1);
        }

        // Empty value means "not set"
        if ($value === '') {
            return null;
        }

        return [$name, $value];
    }
}
