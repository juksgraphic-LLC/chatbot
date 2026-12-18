<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Storage;

use Juksgraphic\ChatBot\Exceptions\StorageException;
use PDO;
use PDOException;

/**
 * Creates the tables used by PdoStore.
 *
 * Supports SQLite, MySQL / MariaDB and PostgreSQL.
 */
final readonly class PdoSchema
{
    /** Default prefix of the table names. */
    public const string DEFAULT_PREFIX = 'chatbot_';

    /**
     * Create a schema helper.
     *
     * @param  PDO  $pdo  Database connection.
     * @param  string  $prefix  Table name prefix.
     *
     * @throws StorageException When the prefix is unsafe.
     */
    public function __construct(
        /** Database connection. */
        private PDO $pdo,
        /** Table name prefix. */
        public string $prefix = self::DEFAULT_PREFIX,
    ) {
        if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
            throw StorageException::invalidPrefix($prefix);
        }
    }

    /**
     * Name of the conversations table.
     *
     * @return string
     */
    public function conversationsTable(): string
    {
        return $this->prefix.'conversations';
    }

    /**
     * Name of the answers table.
     *
     * @return string
     */
    public function answersTable(): string
    {
        return $this->prefix.'answers';
    }

    /**
     * Create the tables if they do not exist.
     *
     * @return void
     *
     * @throws StorageException When the driver is unknown or SQL fails.
     */
    public function create(): void
    {
        try {
            foreach ($this->statements() as $sql) {
                $this->pdo->exec($sql);
            }
        } catch (PDOException $error) {
            throw StorageException::queryFailed('create the chatbot tables', $error);
        }
    }

    /**
     * Get the SQL for a driver.
     *
     * @param  string|null  $driver  "sqlite", "mysql", "pgsql", null for current.
     * @return list<string> CREATE statements.
     *
     * @throws StorageException When the driver is unknown.
     */
    public function statements(?string $driver = null): array
    {
        $driver ??= (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        // Long text type differs per driver
        $longText = match ($driver) {
            'sqlite', 'pgsql' => 'TEXT',
            'mysql' => 'MEDIUMTEXT',
            default => throw StorageException::unsupportedDriver($driver),
        };

        $isMysql = $driver === 'mysql';
        $tableOptions = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
        $conversations = $this->conversationsTable();
        $answers = $this->answersTable();

        // MySQL: index inside the table, others: separate statement
        $inlineIndex = $isMysql ? ",\n                INDEX {$conversations}_owner (owner_id, updated_at)" : '';

        $statements = [
            "CREATE TABLE IF NOT EXISTS {$conversations} (
                id VARCHAR(64) NOT NULL PRIMARY KEY,
                owner_id VARCHAR(191) NULL,
                title VARCHAR(255) NOT NULL DEFAULT '',
                answers_count INTEGER NOT NULL DEFAULT 0,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NOT NULL{$inlineIndex}
            ){$tableOptions}",
            "CREATE TABLE IF NOT EXISTS {$answers} (
                conversation_id VARCHAR(64) NOT NULL,
                position INTEGER NOT NULL,
                question {$longText} NOT NULL,
                answer {$longText} NOT NULL,
                sources {$longText} NULL,
                model VARCHAR(191) NOT NULL DEFAULT '',
                prompt_tokens INTEGER NOT NULL DEFAULT 0,
                completion_tokens INTEGER NOT NULL DEFAULT 0,
                total_tokens INTEGER NOT NULL DEFAULT 0,
                truncated SMALLINT NOT NULL DEFAULT 0,
                refusal_reason VARCHAR(64) NULL,
                created_at VARCHAR(32) NOT NULL,
                PRIMARY KEY (conversation_id, position)
            ){$tableOptions}",
        ];

        if (! $isMysql) {
            $statements[] = "CREATE INDEX IF NOT EXISTS {$conversations}_owner ON {$conversations} (owner_id, updated_at)";
        }

        return $statements;
    }
}
