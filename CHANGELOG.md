# Changelog

All notable changes to `chatbot` will be documented in this file.

## 1.0.0 - 2026-12-18

First complete release: a configurable chatbot for OpenAI-compatible APIs (Cerebras by default) with RAG.

- **Chat**: `ChatBot` facade, `ask()` / `askStream()`, `answers()`, `questions()`, history with `historyLimit()`.
- **Configuration**: name, behavior, language, allowed and forbidden topics, refusal message, strict mode, model options;
  `config()` / `configure()`.
- **Storage**: database (`PdoStore`, MySQL / PostgreSQL / SQLite, one owner per user) and guest `export()` / `import()`.
- **RAG**: text, Markdown, JSON and PDF documents; BM25 keyword, embedding and hybrid search; vector stores
  (memory, JSON file, PDO, pgvector); index cache.
- **Guards**: length, forbidden topics, no source, classifier; refusals cost 0 tokens and never return to the model.
- **Production**: retrying HTTP client, PSR-3 logs, event hooks, streaming (SSE).
- Every part is a strategy behind an interface in `src/Contracts`.

### Step 11 – Documentation and examples
- Root README rewritten as the user guide; folder READMEs and `architecture.docx` brought up to date.
- Added `examples/web` (JSON API, SSE endpoint, demo page with `localStorage`) and `examples/laravel`
  (controller, routes, migration).
- Examples default to `gpt-oss-120b`.
- CI runs without the `live`, `mysql` and `pgsql` groups; pdftotext tests are skipped on Windows.
- `.gitattributes` keeps examples, `.env.example` and `architecture.docx` out of the package.
- Issue template links point to this repository.

### Step 10 – Options
- Streaming: `StreamingHttpClientInterface` (`CurlHttpClient`, `FakeHttpClient`, `RetryingHttpClient`),
  `StreamingProviderInterface` (`OpenAiCompatibleProvider::stream()`), `SseParser`, `StreamedReply`,
  `FakeHttpClient::sse()`, `ChatBot::askStream()`.
- PDF: `PdfExtractorInterface`, `PdfLoader`, `PdfParserExtractor` (suggests `smalot/pdfparser`), `PdftotextExtractor`;
  `KnowledgeBase::addLoader()`, `ChatBot::addLoader()`; `DocumentLoadException::noPdfReader()` / `pdfFailed()`.
- Classifier: `ClassifierGuard`, `GuardResult::OFF_TOPIC`, `ChatBot::useClassifier()`.
- pgvector: `SearchableVectorStoreInterface`, `PgVectorStore`; `EmbeddingRetriever` ranks in the store when it can;
  `StorageException::needsPostgres()`.
- `composer test` also excludes the `pgsql` group. Added `examples/step10-options.php`.

### Step 9 – Production helpers
- Added dependency `psr/log` ^3.0.
- Added `Http\RetryingHttpClient` (retries network errors, 408, 429, 5xx; doubling wait; `Retry-After`; PSR-3 warnings).
- Added `src/Events`: `Event`, `ChatEvent`, `EventDispatcher`, `LogListener`; `ChatBot::on()`, `logger()`, `events()`.
- Added `IndexCacheInterface`, `Rag\FileIndexCache`, `Rag\InMemoryIndexCache`; `KnowledgeBase::useCache()`, `fingerprint()`,
  `CACHE_VERSION`; `ChatBot::indexCache()`.
- `KnowledgeBase::documents()` no longer needs indexing.
- `ChatBot::ask()` runs the guards before the search too: early refusals skip the search.
- Added `examples/step9-production.php`.

### Step 8 – Embeddings
- Added `EmbedderInterface` and `VectorStoreInterface`.
- Added `src/Embeddings`: `OpenAiCompatibleEmbedder` (batches, `dimensions`), `EmbeddingRetriever` (cosine, `minScore` 0.3,
  vector cache by `sha256(model + text)`), `InMemoryVectorStore`, `JsonFileVectorStore` (file locks), `PdoVectorStore`, `Vector`.
- Added `Rag\HybridRetriever` (Reciprocal Rank Fusion of any retrievers).
- Added `KnowledgeBase::useRetriever()` / `retriever()`, `ChatBot::useRetriever()` and `ChatBot::embeddings()`.
- Added `BaseUrl::Mistral`, `BaseUrl::Gemini` and `BaseUrl::Ollama`.
- Added `EmbeddingException`, `StorageException::fileFailed()` / `invalidFile()`.
- Added `examples/step8-embeddings.php` and `EMBEDDINGS_*` in `.env.example`.

### Step 7 – Guards
- Added `GuardInterface` and `src/Guard`: `GuardResult`, `QuestionLengthGuard`, `ForbiddenTopicsGuard`,
  `NoSourceGuard`, `GuardChain` (first refusal wins).
- `ChatBot::ask()` runs the guards before the API: refusals cost 0 tokens.
- Added `ChatBot::check()`, `guards()`, `addGuard()`, `useGuards()`.
- `Answer` gains `refusalReason`, `isRefused()`, `refusal()`, `asRefused()`; `toArray()` adds `refused` and `refusalReason`.
- A model reply equal to the refusal message is marked refused (reason `model`).
- `Conversation::messages()` skips refused answers.
- `PdoStore`: new `refusal_reason` column (`ALTER TABLE chatbot_answers ADD refusal_reason VARCHAR(64) NULL;` for old tables).
- Added `examples/step7-guards.php`.

### Step 6 – Answers from documents (RAG)
- Added `KnowledgeBase`, `TextLoader`, `JsonLoader`, `ParagraphChunker`, `Tokenizer`, `KeywordRetriever` (BM25),
  `Document`, `Chunk`, `Source` in `src/Rag`.
- Added `DocumentLoaderInterface`, `ChunkerInterface`, `RetrieverInterface` and `DocumentLoadException`.
- `PromptBuilderInterface::build()` takes `?array $sources`; `SystemPromptBuilder` writes a `# Context` section,
  and `strict()` now forces document-only answers.
- `Answer` has `sources` (exported in `toArray()`); `PdoStore` saves them in a new `sources` column.
- `ChatBot`: files given to the constructor are used; added `addFile()`, `addText()`, `knowledge()`,
  `knowledgeBase()`, `topK()`, `search()`; `systemPrompt()` accepts a question.
- Added `examples/step6-rag.php` with `examples/docs`.

### Step 5 – Saving conversations
- Added `ConversationStoreInterface`, `InMemoryStore`, `PdoStore` (SQLite, MySQL, PostgreSQL) and `PdoSchema`.
- Added `StorageException`.
- `ChatBot`: added `store()`, `conversation()`, `conversationId()`, `conversations()`, `deleteConversation()`,
  `export()`, `import()`. Conversations are saved after each answer.
- `Conversation`: ids are validated (1-64 safe characters), added `title()`.
- Optional MySQL tests (`--group=mysql`), excluded from `composer test`. Added `examples/step5-storage.php`.

### Step 4 – Name, behavior and scope
- Added `PromptBuilderInterface` and `SystemPromptBuilder` (identity, behavior, language, scope, rules).
- `ChatBot`: added `name()`, `behavior()`, `language()`, `persona()`, `allowedTopics()`, `forbiddenTopics()`,
  `refusalMessage()`, `strict()`, `scope()`, `usePromptBuilder()`, `configure()`, `config()`, `systemPrompt()`.
- Every request now starts with the system prompt (default name: `Assistant`).
- Live tests for name, refusal and in-scope answers. Added `examples/step4-persona.php`.

### Step 3 – ChatBot, answers and memory
- Added `ChatBot` facade: `ask()`, `answers()`, `questions()`, `lastAnswer()`, `history()`, `reset()`,
  `temperature()`, `maxTokens()`, `historyLimit()`, `useOptions()`, `useProvider()`.
- Added `Role`, `Message`, `Answer`, `Conversation` and `MessageBuilder` in `src/Conversation`.
- Added `ConfigurationException::invalidData()`.
- Live tests: higher `maxTokens` for reasoning models, new chat memory test.
- Added `examples/step3-chatbot.php`.

### Step 2 – HTTP client and provider
- Added `HttpClientInterface` and `ProviderInterface` in `src/Contracts`.
- Added `HttpResponse`, `CurlHttpClient` and `FakeHttpClient` in `src/Http`.
- Added `OpenAiCompatibleProvider`, `ChatResponse` and `Usage` in `src/Providers`.
- Added `ApiException`, `AuthenticationException`, `RateLimitException`, `ConnectionException`.
- Added `ConfigurationException::missingExtension()` and `::invalidMessage()`.
- Added local echo server tests for cURL, optional live Cerebras test, `examples/`.
- Added `.env.example`, git-ignored `.env`, and `Tests\Support\EnvLoader` for examples and live tests.

### Step 1 – Configuration
- Added `Persona`, `Scope`, `ModelOptions` and `BaseUrl` in `src/Config`.
- Added `ChatBotException` and `ConfigurationException` in `src/Exceptions`.
- Added Pest tests and architecture rules.
