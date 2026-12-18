<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Storage;

use DateTimeImmutable;
use DateTimeZone;
use Juksgraphic\ChatBot\Contracts\ConversationStoreInterface;
use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Conversation\Conversation;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use PDO;
use PDOException;

/**
 * Saves conversations in a SQL database with PDO.
 *
 * Each store belongs to one owner (a user id).
 * It never reads or writes other owners' rows.
 */
final readonly class PdoStore implements ConversationStoreInterface
{
    /** Date format: UTC with microseconds, sortable as text. */
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    /** Owner id as text, null for guests. */
    public ?string $ownerId;

    /** Table names helper. */
    private PdoSchema $schema;

    /**
     * Create a database store.
     *
     * @param  PDO  $pdo  Connection in exception error mode.
     * @param  string|int|null  $ownerId  Logged user id, null for guests.
     * @param  string  $prefix  Table name prefix.
     *
     * @throws StorageException When PDO or the prefix is not valid.
     */
    public function __construct(
        /** Database connection. */
        private PDO $pdo,
        string|int|null $ownerId = null,
        string $prefix = PdoSchema::DEFAULT_PREFIX,
    ) {
        if ($pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw StorageException::wrongErrorMode();
        }

        $this->ownerId = $ownerId === null ? null : (string) $ownerId;
        $this->schema = new PdoSchema($pdo, $prefix);
    }

    /**
     * Create the tables if they do not exist.
     *
     * @return self
     *
     * @throws StorageException When SQL fails.
     */
    public function createTables(): self
    {
        $this->schema->create();

        return $this;
    }

    /**
     * Load a conversation of this owner.
     *
     * @param  string  $id  Conversation id.
     * @return Conversation|null Null when missing or owned by someone else.
     *
     * @throws StorageException When the query fails.
     */
    public function load(string $id): ?Conversation
    {
        if (! $this->owns($id)) {
            return null;
        }

        try {
            $rows = $this->pdo->prepare("SELECT * FROM {$this->schema->answersTable()} WHERE conversation_id = ? ORDER BY position");
            $rows->execute([$id]);

            $answers = array_map($this->rowToAnswer(...), $rows->fetchAll(PDO::FETCH_ASSOC));

            return new Conversation($id, $answers);
        } catch (PDOException $error) {
            throw StorageException::queryFailed("load conversation \"{$id}\"", $error);
        } catch (ChatBotException $error) {
            throw StorageException::queryFailed("read conversation \"{$id}\"", $error);
        }
    }

    /**
     * Save a conversation for this owner.
     *
     * Old answers are replaced in one transaction.
     *
     * @param  Conversation  $conversation  Conversation to save.
     * @return void
     *
     * @throws StorageException When it belongs to another owner or SQL fails.
     */
    public function save(Conversation $conversation): void
    {
        $now = self::now();

        try {
            $this->pdo->beginTransaction();

            $this->saveConversationRow($conversation, $now);
            $this->saveAnswerRows($conversation);

            $this->pdo->commit();
        } catch (PDOException $error) {
            $this->rollBack();

            throw StorageException::queryFailed("save conversation \"{$conversation->id}\"", $error);
        } catch (StorageException $error) {
            $this->rollBack();

            throw $error;
        }
    }

    /**
     * Delete a conversation of this owner.
     *
     * @param  string  $id  Conversation id.
     * @return void
     *
     * @throws StorageException When SQL fails.
     */
    public function delete(string $id): void
    {
        // Only delete this owner's rows
        if (! $this->owns($id)) {
            return;
        }

        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare("DELETE FROM {$this->schema->answersTable()} WHERE conversation_id = ?")->execute([$id]);
            $this->pdo->prepare("DELETE FROM {$this->schema->conversationsTable()} WHERE id = ?")->execute([$id]);
            $this->pdo->commit();
        } catch (PDOException $error) {
            $this->rollBack();

            throw StorageException::queryFailed("delete conversation \"{$id}\"", $error);
        }
    }

    /**
     * List this owner's conversations, newest first.
     *
     * @return list<array{id: string, title: string, answers: int, updatedAt: string}>
     *
     * @throws StorageException When SQL fails.
     */
    public function all(): array
    {
        try {
            [$ownerSql, $ownerParams] = $this->ownerFilter();

            $rows = $this->pdo->prepare(
                "SELECT id, title, answers_count, updated_at FROM {$this->schema->conversationsTable()}
                WHERE {$ownerSql} ORDER BY updated_at DESC, id"
            );
            $rows->execute($ownerParams);

            return array_map(fn (array $row) => [
                'id' => (string) $row['id'],
                'title' => (string) $row['title'],
                'answers' => (int) $row['answers_count'],
                'updatedAt' => (string) $row['updated_at'],
            ], $rows->fetchAll(PDO::FETCH_ASSOC));
        } catch (PDOException $error) {
            throw StorageException::queryFailed('list conversations', $error);
        }
    }

    /**
     * Tell if this owner has this conversation.
     *
     * @param  string  $id  Conversation id.
     * @return bool
     *
     * @throws StorageException When the query fails.
     */
    private function owns(string $id): bool
    {
        try {
            [$ownerSql, $ownerParams] = $this->ownerFilter();

            $found = $this->pdo->prepare("SELECT id FROM {$this->schema->conversationsTable()} WHERE id = ? AND {$ownerSql}");
            $found->execute([$id, ...$ownerParams]);

            return $found->fetchColumn() !== false;
        } catch (PDOException $error) {
            throw StorageException::queryFailed("find conversation \"{$id}\"", $error);
        }
    }

    /**
     * Insert or update the conversation row.
     *
     * @param  Conversation  $conversation  Conversation to save.
     * @param  string  $now  Current date.
     * @return void
     *
     * @throws StorageException When another owner has this id.
     */
    private function saveConversationRow(Conversation $conversation, string $now): void
    {
        $table = $this->schema->conversationsTable();

        $existing = $this->pdo->prepare("SELECT owner_id FROM {$table} WHERE id = ?");
        $existing->execute([$conversation->id]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            $this->pdo->prepare(
                "INSERT INTO {$table} (id, owner_id, title, answers_count, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([$conversation->id, $this->ownerId, $this->title($conversation), $conversation->count(), $now, $now]);

            return;
        }

        $rowOwner = $row['owner_id'] === null ? null : (string) $row['owner_id'];

        if ($rowOwner !== $this->ownerId) {
            throw StorageException::forbidden($conversation->id);
        }

        $this->pdo->prepare("UPDATE {$table} SET title = ?, answers_count = ?, updated_at = ? WHERE id = ?")
            ->execute([$this->title($conversation), $conversation->count(), $now, $conversation->id]);
    }

    /**
     * Replace all answer rows.
     *
     * @param  Conversation  $conversation  Conversation to save.
     * @return void
     */
    private function saveAnswerRows(Conversation $conversation): void
    {
        $table = $this->schema->answersTable();

        $this->pdo->prepare("DELETE FROM {$table} WHERE conversation_id = ?")->execute([$conversation->id]);

        $insert = $this->pdo->prepare(
            "INSERT INTO {$table} (conversation_id, position, question, answer, sources, model,
                prompt_tokens, completion_tokens, total_tokens, truncated, refusal_reason, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        foreach ($conversation->answers() as $position => $answer) {
            $sources = $answer->toArray()['sources'];

            $insert->execute([
                $conversation->id,
                $position,
                $answer->question,
                $answer->content,
                $sources === [] ? null : json_encode($sources, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $answer->model,
                $answer->usage->promptTokens,
                $answer->usage->completionTokens,
                $answer->usage->totalTokens,
                $answer->truncated ? 1 : 0,
                $answer->refusalReason,
                $answer->createdAt->format(DATE_ATOM),
            ]);
        }
    }

    /**
     * Turn a database row into an Answer.
     *
     * @param  array<string, mixed>  $row  Row from the answers table.
     * @return Answer
     */
    private function rowToAnswer(array $row): Answer
    {
        return Answer::fromArray([
            'question' => (string) $row['question'],
            'answer' => (string) $row['answer'],
            'sources' => json_decode((string) ($row['sources'] ?? ''), true) ?: [],
            'model' => (string) $row['model'],
            'usage' => [
                'promptTokens' => (int) $row['prompt_tokens'],
                'completionTokens' => (int) $row['completion_tokens'],
                'totalTokens' => (int) $row['total_tokens'],
            ],
            'truncated' => (bool) $row['truncated'],
            'refusalReason' => $row['refusal_reason'] ?? null,
            'createdAt' => (string) $row['created_at'],
        ]);
    }

    /**
     * Build the SQL filter for this owner.
     *
     * @return array{0: string, 1: list<string>} SQL and its parameters.
     */
    private function ownerFilter(): array
    {
        return $this->ownerId === null ? ['owner_id IS NULL', []] : ['owner_id = ?', [$this->ownerId]];
    }

    /**
     * Get a title that fits the column.
     *
     * @param  Conversation  $conversation  Conversation to name.
     * @return string
     */
    private function title(Conversation $conversation): string
    {
        return $conversation->title(255);
    }

    /**
     * Undo the open transaction, if any.
     *
     * @return void
     */
    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * Current date in UTC, sortable as text.
     *
     * @return string
     */
    private static function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(self::DATE_FORMAT);
    }
}
