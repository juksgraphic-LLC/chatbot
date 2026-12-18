<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Embeddings;

use Juksgraphic\ChatBot\Contracts\SearchableVectorStoreInterface;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use PDO;
use PDOException;

/**
 * Keeps and searches vectors in PostgreSQL (pgvector).
 *
 * The cosine is computed by the database:
 * good for tens of thousands of chunks.
 * Needs the "vector" extension.
 */
final readonly class PgVectorStore implements SearchableVectorStoreInterface
{
    /** Default prefix of the table name. */
    public const string DEFAULT_PREFIX = 'chatbot_';

    /** Keys sent per query. */
    public const int KEYS_PER_QUERY = 1000;

    /** Table name, like "chatbot_pgvectors". */
    public string $table;

    /**
     * Create a pgvector store.
     *
     * @param  PDO  $pdo  PostgreSQL connection with ERRMODE_EXCEPTION.
     * @param  string  $prefix  Table name prefix.
     *
     * @throws StorageException When PDO or the prefix is not valid.
     */
    public function __construct(
        /** PostgreSQL connection. */
        private PDO $pdo,
        string $prefix = self::DEFAULT_PREFIX,
    ) {
        if ($pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw StorageException::wrongErrorMode('PgVectorStore');
        }

        if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
            throw StorageException::invalidPrefix($prefix);
        }

        $this->table = $prefix.'pgvectors';
    }

    /**
     * Turn a vector into pgvector text.
     *
     * @param  array<int, float|int>  $vector  Vector.
     * @return string Like "[0.1,0.2]".
     */
    public static function toLiteral(array $vector): string
    {
        return '['.implode(',', array_map(fn (float|int $value) => sprintf('%.9g', $value), $vector)).']';
    }

    /**
     * Read pgvector text.
     *
     * @param  string  $literal  Like "[0.1,0.2]".
     * @return list<float>
     */
    public static function fromLiteral(string $literal): array
    {
        $inside = trim($literal, " []\n");

        return $inside === '' ? [] : array_map(floatval(...), explode(',', $inside));
    }

    /**
     * Get the setup SQL.
     *
     * @return list<string> Extension, then table.
     */
    public function createSql(): array
    {
        return [
            'CREATE EXTENSION IF NOT EXISTS vector',
            "CREATE TABLE IF NOT EXISTS {$this->table} (
                vector_key CHAR(64) NOT NULL PRIMARY KEY,
                embedding vector NOT NULL
            )",
        ];
    }

    /**
     * Get the search SQL for some keys.
     *
     * @param  int  $keyCount  Number of keys in the IN list.
     * @return string Params: vector, keys..., vector, minScore, vector, limit.
     */
    public function searchSql(int $keyCount): string
    {
        $marks = implode(', ', array_fill(0, max(1, $keyCount), '?'));

        return "SELECT vector_key, 1 - (embedding <=> CAST(? AS vector)) AS score
            FROM {$this->table}
            WHERE vector_key IN ({$marks})
              AND 1 - (embedding <=> CAST(? AS vector)) >= ?
            ORDER BY embedding <=> CAST(? AS vector)
            LIMIT ?";
    }

    /**
     * Create the extension and the table.
     *
     * @return self
     *
     * @throws StorageException When not PostgreSQL or SQL fails.
     */
    public function createTable(): self
    {
        $this->requirePgsql();

        try {
            foreach ($this->createSql() as $sql) {
                $this->pdo->exec($sql);
            }
        } catch (PDOException $error) {
            throw StorageException::queryFailed('create the pgvector table (is the "vector" extension installed?)', $error);
        }

        return $this;
    }

    /**
     * Find saved vectors.
     *
     * @param  list<string>  $keys  Vector keys.
     * @return array<string, list<float>>
     *
     * @throws StorageException When the query fails.
     */
    public function find(array $keys): array
    {
        $found = [];

        $this->eachBatch($keys, 'read vectors', function (array $batch, string $marks) use (&$found): void {
            $rows = $this->pdo->prepare("SELECT vector_key, embedding::text AS embedding FROM {$this->table} WHERE vector_key IN ({$marks})");
            $rows->execute($batch);

            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $found[trim((string) $row['vector_key'])] = self::fromLiteral((string) $row['embedding']);
            }
        });

        return $found;
    }

    /**
     * Tell which keys are saved.
     *
     * @param  list<string>  $keys  Keys to check.
     * @return list<string>
     *
     * @throws StorageException When the query fails.
     */
    public function existing(array $keys): array
    {
        $found = [];

        $this->eachBatch($keys, 'check vectors', function (array $batch, string $marks) use (&$found): void {
            $rows = $this->pdo->prepare("SELECT vector_key FROM {$this->table} WHERE vector_key IN ({$marks})");
            $rows->execute($batch);

            array_push($found, ...array_map(fn (mixed $key) => trim((string) $key), $rows->fetchAll(PDO::FETCH_COLUMN)));
        });

        return $found;
    }

    /**
     * Find the closest vectors, in the database.
     *
     * @param  list<float>  $vector  Question vector.
     * @param  list<string>  $keys  Keys allowed in the results.
     * @param  int  $limit  Max results.
     * @param  float  $minScore  Lowest cosine kept.
     * @return array<string, float> Cosine by key, best first.
     *
     * @throws StorageException When the query fails.
     */
    public function search(array $vector, array $keys, int $limit, float $minScore): array
    {
        $literal = self::toLiteral($vector);
        $scores = [];

        $this->eachBatch($keys, 'search vectors', function (array $batch) use (&$scores, $literal, $limit, $minScore): void {
            $rows = $this->pdo->prepare($this->searchSql(count($batch)));
            $rows->execute([$literal, ...$batch, $literal, $minScore, $literal, $limit]);

            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $scores[trim((string) $row['vector_key'])] = (float) $row['score'];
            }
        });

        // Batches are merged, then cut again
        arsort($scores);

        return array_slice($scores, 0, max(0, $limit), true);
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

        $this->requirePgsql();

        try {
            $this->pdo->beginTransaction();
            $insert = $this->pdo->prepare("INSERT INTO {$this->table} (vector_key, embedding) VALUES (?, CAST(? AS vector))
                ON CONFLICT (vector_key) DO UPDATE SET embedding = EXCLUDED.embedding");

            foreach ($vectors as $key => $vector) {
                $insert->execute([(string) $key, self::toLiteral($vector)]);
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
        $this->requirePgsql();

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
        $this->requirePgsql();

        try {
            return (int) $this->pdo->query("SELECT COUNT(*) FROM {$this->table}")->fetchColumn();
        } catch (PDOException $error) {
            throw StorageException::queryFailed('count vectors', $error);
        }
    }

    /**
     * Run a query per batch of keys.
     *
     * @param  list<string>  $keys  All keys.
     * @param  string  $action  For the error message.
     * @param  callable(list<string>, string): void  $query  Gets a batch and its "?" list.
     * @return void
     *
     * @throws StorageException When not PostgreSQL or a query fails.
     */
    private function eachBatch(array $keys, string $action, callable $query): void
    {
        $this->requirePgsql();

        try {
            foreach (array_chunk(array_values(array_unique($keys)), self::KEYS_PER_QUERY) as $batch) {
                $query($batch, implode(', ', array_fill(0, count($batch), '?')));
            }
        } catch (PDOException $error) {
            throw StorageException::queryFailed($action, $error);
        }
    }

    /**
     * Fail when the connection is not PostgreSQL.
     *
     * @return void
     *
     * @throws StorageException When the driver is not pgsql.
     */
    private function requirePgsql(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver !== 'pgsql') {
            throw StorageException::needsPostgres('PgVectorStore', $driver);
        }
    }
}
