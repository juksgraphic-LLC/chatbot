<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Exceptions;

use Throwable;

/**
 * Thrown when history cannot be loaded or saved.
 */
final class StorageException extends ChatBotException
{
    /**
     * Create an error for a failed query.
     *
     * @param  string  $action  What was being done.
     * @param  Throwable  $error  Original database error.
     * @return self
     */
    public static function queryFailed(string $action, Throwable $error): self
    {
        return new self("Could not {$action}: {$error->getMessage()}", 0, $error);
    }

    /**
     * Create an error for a missing conversation.
     *
     * @param  string  $id  Conversation id.
     * @return self
     */
    public static function notFound(string $id): self
    {
        return new self("The conversation \"{$id}\" does not exist.");
    }

    /**
     * Create an error for another owner's conversation.
     *
     * @param  string  $id  Conversation id.
     * @return self
     */
    public static function forbidden(string $id): self
    {
        return new self("The conversation \"{$id}\" belongs to another owner.");
    }

    /**
     * Create an error for a missing store.
     *
     * @param  string  $method  Method that needs a store.
     * @return self
     */
    public static function noStore(string $method): self
    {
        return new self("{$method}() needs a store: call store() first.");
    }

    /**
     * Create an error for an unknown database driver.
     *
     * @param  string  $driver  PDO driver name.
     * @return self
     */
    public static function unsupportedDriver(string $driver): self
    {
        return new self("The database driver \"{$driver}\" is not supported (use sqlite, mysql or pgsql).");
    }

    /**
     * Create an error for an unsafe table prefix.
     *
     * @param  string  $prefix  Given prefix.
     * @return self
     */
    public static function invalidPrefix(string $prefix): self
    {
        return new self("The table prefix \"{$prefix}\" may only contain letters, digits and underscores.");
    }

    /**
     * Create an error for a silent PDO connection.
     *
     * @param  string  $class  Class that needs the PDO.
     * @return self
     */
    public static function wrongErrorMode(string $class = 'PdoStore'): self
    {
        return new self("{$class} needs PDO::ATTR_ERRMODE set to PDO::ERRMODE_EXCEPTION.");
    }

    /**
     * Create an error for a store that needs PostgreSQL.
     *
     * @param  string  $class  Store class.
     * @param  string  $driver  Driver given.
     * @return self
     */
    public static function needsPostgres(string $class, string $driver): self
    {
        return new self("{$class} needs a PostgreSQL connection with pgvector, \"{$driver}\" given.");
    }

    /**
     * Create an error for a file that cannot be used.
     *
     * @param  string  $action  What failed, like "write".
     * @param  string  $path  File path.
     * @return self
     */
    public static function fileFailed(string $action, string $path): self
    {
        return new self("Could not {$action} the file \"{$path}\".");
    }

    /**
     * Create an error for a damaged file.
     *
     * @param  string  $path  File path.
     * @param  string  $expected  Expected content.
     * @return self
     */
    public static function invalidFile(string $path, string $expected): self
    {
        return new self("The file \"{$path}\" is invalid: expected {$expected}.");
    }
}
