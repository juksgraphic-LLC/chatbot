<?php

use Juksgraphic\ChatBot\Embeddings\EmbeddingRetriever;
use Juksgraphic\ChatBot\Embeddings\PgVectorStore;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Tests\Support\FakeEmbedder;
use Juksgraphic\ChatBot\Tests\Support\SearchableMemoryStore;

// ---------- PgVectorStore without PostgreSQL ----------

it('writes and reads pgvector text', function () {
    expect(PgVectorStore::toLiteral([0.5, -1, 0.123456789123]))->toBe('[0.5,-1,0.123456789]')
        ->and(PgVectorStore::fromLiteral('[0.5,-1,0.123456789]'))->toBe([0.5, -1.0, 0.123456789])
        ->and(PgVectorStore::fromLiteral('[]'))->toBe([]);
});

it('writes the setup and search SQL', function () {
    $store = new PgVectorStore(sqlite(), 'shop_');

    expect($store->table)->toBe('shop_pgvectors')
        ->and($store->createSql()[0])->toBe('CREATE EXTENSION IF NOT EXISTS vector')
        ->and($store->createSql()[1])->toContain('embedding vector NOT NULL')
        ->and(substr_count($store->searchSql(3), '?'))->toBe(3 + 5)
        ->and($store->searchSql(3))->toContain('ORDER BY embedding <=> CAST(? AS vector)');
});

it('needs PostgreSQL to run queries', function () {
    (new PgVectorStore(sqlite()))->count();
})->throws(StorageException::class, 'needs a PostgreSQL connection with pgvector, "sqlite" given');

it('refuses a silent PDO or an unsafe prefix', function (Closure $build) {
    $build();
})->throws(StorageException::class)->with([
    'silent PDO' => [fn () => new PgVectorStore(new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]))],
    'unsafe prefix' => [fn () => new PgVectorStore(sqlite(), 'a-b')],
]);

// ---------- EmbeddingRetriever with a searchable store ----------

/** Shop chunks, with the same text twice. */
function searchableChunks(): array
{
    return [
        new Chunk('faq.md', 0, 'La livraison prend 3 jours.'),
        new Chunk('retours.md', 0, 'Le retour est gratuit.'),
        new Chunk('copie.md', 0, 'La livraison prend 3 jours.'),
    ];
}

it('lets the store rank, without loading vectors in PHP', function () {
    $store = new SearchableMemoryStore;
    $retriever = new EmbeddingRetriever(new FakeEmbedder, $store);
    $retriever->index(searchableChunks());

    $files = array_map(fn ($source) => $source->file, $retriever->retrieve('Mon colis arrive quand ?', 4));

    expect($files)->toBe(['faq.md', 'copie.md'])
        ->and($store->calls)->toBe(['existing', 'save', 'search'])
        ->and($store->count())->toBe(2);
});

it('embeds nothing again with a searchable store', function () {
    $store = new SearchableMemoryStore;
    $embedder = new FakeEmbedder;
    (new EmbeddingRetriever($embedder, $store))->index(searchableChunks());
    (new EmbeddingRetriever($embedder, $store))->index(searchableChunks());

    expect($embedder->textsSent())->toBe(2);
});

it('applies the limit and the minimum score in the store', function () {
    $retriever = new EmbeddingRetriever(new FakeEmbedder, new SearchableMemoryStore);
    $retriever->index(searchableChunks());

    expect($retriever->retrieve('Mon colis ?', 1))->toHaveCount(1)
        ->and($retriever->retrieve('Des sacs à main ?', 4))->toBe([]);
});

// ---------- Real PostgreSQL ----------

it('keeps and searches vectors in real PostgreSQL', function () {
    $pdo = new PDO((string) getenv('CHATBOT_TEST_PGSQL_DSN'), getenv('CHATBOT_TEST_PGSQL_USER') ?: null, getenv('CHATBOT_TEST_PGSQL_PASSWORD') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $store = (new PgVectorStore($pdo, 'chatbot_test_'))->createTable();

    try {
        $store->save(['a' => [1.0, 0.0], 'b' => [0.0, 1.0], 'c' => [0.9, 0.1]]);

        expect($store->existing(['a', 'x']))->toBe(['a'])
            ->and(array_keys($store->search([1.0, 0.0], ['a', 'b', 'c'], 2, 0.5)))->toBe(['a', 'c'])
            ->and($store->find(['b']))->toBe(['b' => [0.0, 1.0]]);
    } finally {
        $pdo->exec('DROP TABLE IF EXISTS chatbot_test_pgvectors');
    }
})->group('pgsql')->skip(fn () => ! getenv('CHATBOT_TEST_PGSQL_DSN'), 'Set CHATBOT_TEST_PGSQL_DSN to run pgvector tests.');
