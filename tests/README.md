# tests

Tests are written with [Pest](https://pestphp.com). The folders mirror `src/`.

```bash
composer test              # run all tests
vendor/bin/pest --filter=Persona   # run one group
composer format            # fix code style with Pint
```

| File / folder | What it checks |
|---|---|
| `ArchTest.php` | Architecture rules: strict types, no debug calls, config classes `final readonly` and only using `Exceptions`, contracts are interfaces, `Http` / `Providers` / `Conversation` / `Prompt` / `Storage` / `Rag` classes and `ChatBot` are `final`, all exceptions extend `ChatBotException` |
| `ChatBotTest.php` | The `ChatBot` facade with `FakeHttpClient`: ask, history, limits, reset, options, custom provider |
| `ChatBotPersonaTest.php` | `ChatBot` persona and scope methods, `configure()` / `config()`, custom prompt builder |
| `ChatBotStorageTest.php` | `ChatBot` with stores: auto save, resume in a new request, list, delete, export / import |
| `Storage/StoreContractTest.php` | The same tests run on **every** store (`InMemoryStore`, `PdoStore` with SQLite) |
| `Storage/PdoStoreTest.php` | Owners kept apart, rollback, prefix, SQL for MySQL / PostgreSQL |
| `Storage/MysqlStoreTest.php` | Real MySQL (conversations, refusals, vectors), **skipped** unless `CHATBOT_TEST_MYSQL_DSN` is set |
| `ChatBotKnowledgeTest.php` | `ChatBot` with documents: context in the prompt, sources, `topK`, `addFile`, `addText`, saved sources |
| `ChatBotGuardTest.php` | `ChatBot` with guards: refusals without API call, model refusal, saved but not sent back, `check()`, custom guards |
| `Guard/` | `GuardResult`, each guard, `GuardChain` order |
| `ChatBotEmbeddingsTest.php` | `ChatBot` with embeddings: synonym found, hybrid by default, still refuses unknown topics, documents embedded once |
| `Embeddings/` | `Vector`, `OpenAiCompatibleEmbedder` (with `FakeHttpClient`), the vector store contract (memory, JSON file, SQLite), `JsonFileVectorStore`, `PdoVectorStore`, `EmbeddingRetriever` |
| `ChatBotEventsTest.php` | `ChatBot` events order, `on()`, `logger()`, `indexCache()`, answer after a retry |
| `Events/` | `EventDispatcher`, `LogListener` (levels, no texts by default) |
| `ChatBotStreamTest.php` | `askStream()` (pieces, saved answer, refusals, events), `useClassifier()`, `addLoader()` with a PDF |
| `Guard/ClassifierGuardTest.php` | Classifier replies, `failOpen`, one call per question, prompt format |
| `Providers/StreamingTest.php` | `SseParser`, provider `stream()`, errors, reasoning skipped, retried stream |
| `Embeddings/PgVectorStoreTest.php` | pgvector SQL and literals; searchable path of `EmbeddingRetriever`; real PostgreSQL in group `pgsql` (skipped without `CHATBOT_TEST_PGSQL_DSN`) |
| `Rag/Loaders/PdfLoaderTest.php` | Real PDF with pdfparser, fake `pdftotext`, cleaning, errors |
| `Rag/` | `KnowledgeBase`, `ParagraphChunker`, `Tokenizer`, `KeywordRetriever`, `HybridRetriever`, `Source`, loaders, index cache (`IndexCacheTest`) |
| `Fixtures/pdf/garantie.pdf` | A real 2-page text PDF with accents |
| `Fixtures/bin/fake-pdftotext` | A PHP script that acts like `pdftotext` |
| `Fixtures/docs/` | Small shop documents (`.md`, `.txt`, `.json`, a sub-folder, an unsupported `.pdf`) |
| `Prompt/` | `SystemPromptBuilder`: exact prompt text |
| `Config/` | `Persona`, `Scope`, `ModelOptions`, `BaseUrl` |
| `Conversation/` | `Message`, `Answer`, `Conversation`, `MessageBuilder` |
| `Exceptions/` | Exception messages, inheritance, status mapping |
| `Http/` | `HttpResponse`, `FakeHttpClient`, `CurlHttpClient` (against a local server), `RetryingHttpClient` |
| `Providers/` | `OpenAiCompatibleProvider` (with `FakeHttpClient`), `ChatResponse`, `Usage` |
| `Fixtures/echo-server.php` | Tiny local server started with `php -S` by `CurlHttpClientTest` (`/echo`, `/status/{n}`, `/slow`, `/sse`) |
| `Live/` | Real API calls (provider, memory, name, refusal, answers from documents, strict mode, refusals marked, free refusal, real embeddings when `EMBEDDINGS_*` is set, classifier, streaming), **skipped** unless `CEREBRAS_API_KEY` is set |
| `Support/` | Dev helpers, like `EnvLoader` for `.env` files (see its README) |
| `Pest.php` | Shared Pest setup: loads `.env`, defines `apiReply()` (a fake API reply) and `sqlite()` (in-memory database) |

## Rules

- One test file per class: `src/Config/Persona.php` → `tests/Config/PersonaTest.php`.
- No real API call in the default suite. Provider tests use `FakeHttpClient`.
- `CurlHttpClientTest` makes real HTTP calls, but only to a local PHP server on `127.0.0.1`.
- Live tests: put your key in `.env` (copy `.env.example`), then `vendor/bin/pest --group=live`.
  A key set in the shell (`CEREBRAS_API_KEY=xxx vendor/bin/pest --group=live`) wins over `.env`.
- MySQL tests: fill the `CHATBOT_TEST_MYSQL_*` lines of `.env`, then `vendor/bin/pest --group=mysql`.
  They create and drop `chatbot_test_*` tables in the database you give.
- `composer test` excludes the `live`, `mysql` and `pgsql` groups.
- Tests run in random order, so they must not depend on each other.
