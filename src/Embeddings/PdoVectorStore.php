<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Embeddings;

use Juksgraphic\ChatBot\Contracts\VectorStoreInterface;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use PDO;
use PDOException;

/**
 * Keeps vectors in a database table.
 *
 * Works with SQLite, MySQL / MariaDB and PostgreSQL.
 * Vectors are shared by all users.
 */
final readonly class PdoVectorStore implements VectorStoreInterface
{
    /** Default prefix of the table name. */
    public const string DEFAULT_PREFIX = 'chatbot_';

    /** Keys sent per SELECT. */
    public const int KEYS_PER_QUERY = 500;

    /** Table name, like "chatbot_vectors". */
    public string $table;

    /**
     * Create a database store.
     *
     * @param  PDO  $pdo  Connection with ERRMODE_EXCEPTION.
     * @param  string  $prefix  Table name prefix.
     *
     * @throws StorageException When PDO or the prefix is not valid.
     */
    public function __construct(
        /** Database connection. */
        private PDO $pdo,
        string $prefix = self::DEFAULT_PREFIX,
    ) {
        if ($pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw StorageException::wrongErrorMode('PdoVectorStore');
        }

        if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
            throw StorageException::invalidPrefix($prefix);
        }

        $this->table = $prefix.'vectors';
    }

    /**
     * Create the table if it does not exist.
     *
     * @return self
     *
     * @throws StorageException When the driver is unknown or SQL fails.
     */
    public function createTable(): self
    {
        $sql = $this->createSql();

        try {
            $this->pdo->exec($sql);
        } catch (PDOException $error) {
            throw StorageException::queryFailed('create the vectors table', $error);
        }

        return $this;
    }

    /**
     * Get the CREATE TABLE SQL.
     *
     * @param  string|null  $driver  "sqlite", "mysql", "pgsql", null for current.
     * @return string
     *
     * @throws StorageException When the driver is unknown.
     */
    public function createSql(?string $driver = null): string
    {
        $driver ??= $this->driver();

        return match ($driver) {
            'mysql' => "CREATE TABLE IF NOT EXISTS {$this->table} (
                vector_key CHAR(64) NOT NULL PRIMARY KEY,
                vector MEDIUMTEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=ascii",
            'sqlite', 'pgsql' => "CREATE TABLE IF NOT EXISTS {$this->table} (
                vector_key CHAR(64) NOT NULL PRIMARY KEY,
                vector TEXT NOT NULL
            )",
            default => throw StorageException::unsupportedDriver($driver),
        };
    }

    /**
     * Get the insert-or-replace SQL.
     *
     * @param  string|null  $driver  "sqlite", "mysql", "pgsql", null for current.
     * @return string
     *
     * @throws StorageException When the driver is unknown.
     */
    public function saveSql(?string $driver = null): string
    {
        $driver ??= $this->driver();

        return match ($driver) {
            'mysql', 'sqlite' => "REPLACE INTO {$this->table} (vector_key, vector) VALUES (?, ?)",
            'pgsql' => "INSERT INTO {$this->table} (vector_key, vector) VALUES (?, ?)
                ON CONFLICT (vector_key) DO UPDATE SET vector = EXCLUDED.vector",
            default => throw StorageException::unsupportedDriver($driver),
        };
    }

    /**
     * Find saved vectors.
     *
     * @param  list<string>  $keys  Vector keys.
     * @return array<string, list<float>>
     *
     * @throws StorageException When the query fails or data is damaged.
     */
    public function find(array $keys): array
    {
        $found = [];

        try {
            foreach (array_chunk(array_values(array_unique($keys)), self::KEYS_PER_QUERY) as $batch) {
                $marks = implode(', ', array_fill(0, count($batch), '?'));
                $rows = $this->pdo->prepare("SELECT vector_key, vector FROM {$this->table} WHERE vector_key IN ({$marks})");
                $rows->execute($batch);

                foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $key = trim((string) $row['vector_key']);
                    $found[$key] = Vector::unpack((string) $row['vector'])
                        ?? throw StorageException::invalidFile($this->table, "a base64 vector for key {$key}");
                }
            }
        } catch (PDOException $error) {
            throw StorageException::queryFailed('read vectors', $error);
        }

        return $found;
    }

    /**
     * Save vectors in one transaction.
     *
     * @param  array<string, list<float>>  $vectors  Vectors by key.
     * @return void
     *
     * @throws StorageException When writing fails.
     */
    public function save(array $vectors): void
    {
        if ($vectors === []) {
            return;
        }

        $sql = $this->saveSql();

        try {
            $this->pdo->beginTransaction();
            $insert = $this->pdo->prepare($sql);

            foreach ($vectors as $key => $vector) {
                $insert->execute([(string) $key, Vector::pack($vector)]);
            }

            $this->pdo->commit();
        } catch (PDOException $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw StorageException::queryFailed('save vectors', $error);
        }
    }

    /**
     * Remove every vector.
     *
     * @return void
     *
     * @throws StorageException When the query fails.
     */
    public function clear(): void
    {
        try {
            $this->pdo->exec("DELETE FROM {$this->table}");
        } catch (PDOException $error) {
            throw StorageException::queryFailed('clear vectors', $error);
        }
    }

    /**
     * Count saved vectors.
     *
     * @return int
     *
     * @throws StorageException When the query fails.
     */
    public function count(): int
    {
        try {
            return (int) $this->pdo->query("SELECT COUNT(*) FROM {$this->table}")->fetchColumn();
        } catch (PDOException $error) {
            throw StorageException::queryFailed('count vectors', $error);
        }
    }

    /**
     * Get the PDO driver name.
     *
     * @return string Like "mysql".
     */
    private function driver(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }
}
