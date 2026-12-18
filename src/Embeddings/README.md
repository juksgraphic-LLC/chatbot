# Embeddings

Search documents by **meaning**, not only by words.

An **embedding** is a list of numbers (a vector) that represents the meaning of a text.
Texts with close meanings get close vectors: "Mon paquet arrive quand ?" is close to
"La livraison prend 3 à 5 jours", even with no shared word. The closeness is the **cosine** (from -1 to 1).

```
index (once per chunk, cached)                    question (each time)
Chunk text ──► key = sha256(model + text)         question ──► EmbedderInterface ──► vector
                 │                                                                     │
       VectorStoreInterface::find()  ── found ──►  vectors ◄──── cosine with each ─────┘
                 │ missing                                         │
       EmbedderInterface::embed() ──► save()          Source[] (cosine >= minScore, best first)
```

## Classes

| File | Responsibility |
|---|---|
| `OpenAiCompatibleEmbedder.php` | Calls `POST {baseUrl}/embeddings` (OpenAI, Mistral, Ollama...), in batches |
| `EmbeddingRetriever.php` | `RetrieverInterface` by cosine; caches chunk vectors in a store |
| `InMemoryVectorStore.php` | Vectors in PHP memory (tests, scripts) |
| `JsonFileVectorStore.php` | Vectors in one JSON file, with file locks |
| `PdoVectorStore.php` | Vectors in a table `chatbot_vectors` (SQLite, MySQL / MariaDB, PostgreSQL) |
| `PgVectorStore.php` | PostgreSQL + pgvector: vectors **searched in the database** (`SearchableVectorStoreInterface`) |
| `Vector.php` | Math and packing: `normalize`, `cosine`, `dot`, `pack`, `unpack` |

`HybridRetriever` (keywords + embeddings) is in [`Rag/`](../Rag/README.md): it mixes any retrievers.

## Cerebras has no embeddings

The chat stays on Cerebras; embeddings use **another provider with its own client and key**:

| Provider | Base URL | Model | Key |
|---|---|---|---|
| OpenAI | `BaseUrl::OpenAI` | `text-embedding-3-small` (cheap) | yes |
| Mistral | `BaseUrl::Mistral` | `mistral-embed` (good in French) | yes |
| Google Gemini | `BaseUrl::Gemini` | `gemini-embedding-001` (3072 numbers; high cosines, raise `minScore`) | yes, free tier |
| Ollama | `BaseUrl::Ollama` | `nomic-embed-text`, `bge-m3` | no, runs on your computer |

## Use it

```php
$embedder = new OpenAiCompatibleEmbedder(
    BaseUrl::OpenAI,
    new CurlHttpClient(apiKey: $openAiKey),   // not the Cerebras client
    'text-embedding-3-small',
);

$chatBot = new ChatBot('gpt-oss-120b', BaseUrl::Cerebras, new CurlHttpClient(apiKey: $cerebrasKey), [__DIR__.'/docs']);
$chatBot->embeddings($embedder, new PdoVectorStore($pdo));          // hybrid: keywords + meaning
$chatBot->embeddings($embedder, $store, hybrid: false);             // meaning only

// Full control (strategy)
$chatBot->useRetriever(new EmbeddingRetriever($embedder, $store, minScore: 0.4));
```

Without a store, `embeddings()` uses `InMemoryVectorStore`: every request embeds every chunk again.
**Use a lasting store in a web app.**

## Cost and cache

- Each chunk is embedded **once**: its key is `sha256(model name + text)`.
  A changed text or another model gives a new key, so only that chunk is embedded again.
- The same text in two files is embedded once.
- Each question costs **one** small embeddings call (a few tokens), made during the search, before the guards.
- Old keys are not removed automatically; call `$store->clear()` after big document changes.

## Vector stores

```php
new InMemoryVectorStore;                                        // lost after the request
new JsonFileVectorStore(__DIR__.'/storage/vectors.json');       // folder must exist
(new PdoVectorStore($pdo, prefix: 'shop_'))->createTable();     // table shop_vectors
```

Vectors are stored as **base64 of 32-bit floats** (`Vector::pack()`): about 4 times smaller than JSON numbers,
with 7 exact digits, which is plenty for cosine. A 1536-number vector takes about 8 KB.

| Store | Good for | Notes |
|---|---|---|
| `InMemoryVectorStore` | tests, CLI scripts | nothing kept |
| `JsonFileVectorStore` | small sites, up to a few thousand chunks | whole file read once per request; `flock()` keeps parallel writes safe |
| `PdoVectorStore` | most sites | only the needed keys are read; shared by all users (not per owner) |

MySQL table: `vector_key CHAR(64) PRIMARY KEY, vector MEDIUMTEXT`. With these stores the search is done
in PHP (cosine over every chunk): fast for thousands of chunks, but every request loads every vector.

## PgVectorStore (PostgreSQL + pgvector)

For **tens of thousands** of chunks, let PostgreSQL rank:

```php
$pdo = new PDO('pgsql:host=127.0.0.1;dbname=shop', $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$store = (new PgVectorStore($pdo))->createTable();   // CREATE EXTENSION vector + table chatbot_pgvectors

$chatBot->embeddings($embedder, $store);
```

It implements `SearchableVectorStoreInterface`, so `EmbeddingRetriever` changes its work:

| | Other stores | PgVectorStore |
|---|---|---|
| index | loads every vector into PHP | only checks which keys exist (`existing()`) |
| question | cosine in PHP over every chunk | `ORDER BY embedding <=> question LIMIT n` in SQL |

- Needs PHP `pdo_pgsql` and the `vector` extension in PostgreSQL (`CREATE EXTENSION` needs the right).
- The column is `vector` without a size, so any embedding model fits; the search is exact (no HNSW index).
  For millions of rows, use a fixed size column with an HNSW index in your own store.
- Only the keys of the current chunks are searched (`WHERE vector_key IN (...)`, 1000 keys per query).
- ⚠️ Its SQL is unit-tested, but it was **not run against a real PostgreSQL** in this project:
  run `vendor/bin/pest --group=pgsql` with `CHATBOT_TEST_PGSQL_*` set before using it in production.

## minScore

`EmbeddingRetriever` keeps chunks with cosine **≥ 0.3** by default. The right value depends on the model:
check scores with `$chatBot->search('...')` and raise it if unrelated chunks come back.
In strict mode, a question with no chunk above `minScore` is refused by `NoSourceGuard` with **0 chat tokens**.

## Write your own embedder or store

```php
final class MyEmbedder implements EmbedderInterface
{
    public function embed(array $texts): array { /* one list<float> per text, same order */ }

    public function name(): string { return 'my-model-v1'; }   // change it when vectors change
}

final class RedisVectorStore implements VectorStoreInterface
{
    public function find(array $keys): array { /* key => vector, found only */ }
    public function save(array $vectors): void { /* ... */ }
    public function clear(): void { /* ... */ }
    public function count(): int { /* ... */ }
}
```

## Dependencies

`Embeddings` uses `Contracts` (`EmbedderInterface`, `VectorStoreInterface`, `RetrieverInterface`, `HttpClientInterface`),
`Config\BaseUrl`, `Rag\Chunk`, `Rag\Source` and `Exceptions`. Nothing in `Rag` depends on `Embeddings`.
