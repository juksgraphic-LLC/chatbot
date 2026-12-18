# juksgraphic/chatbot

A configurable PHP chatbot library with **RAG** (answers from your own documents) for any
**OpenAI-compatible API**: Cerebras, OpenAI, Mistral, Gemini, Groq, Ollama...

- **Backend only.** No HTML or JavaScript: every result is a plain PHP **array**, ready for `json_encode()`
  and any front-end (Blade, React, Vue, a mobile app...).
- **Trained for one case.** You give the bot a **name**, a **behavior** and a **scope**: the topics it may
  answer, the topics it must refuse, and the exact refusal message.
- **Answers from your files.** Markdown, text, JSON and PDF documents, searched by keywords and/or by meaning.
- **Refuses for free.** Off-topic questions are stopped in PHP **before** any API call: 0 tokens.
- **History everywhere.** In your database for logged-in users, in the browser (`localStorage`) for guests.
- **Every part is replaceable.** HTTP client, API, prompt, storage, search, embeddings, guards... are
  **strategies** behind interfaces.

```php
$chatBot = new ChatBot('gpt-oss-120b', BaseUrl::Cerebras, new CurlHttpClient(apiKey: $key), [__DIR__.'/docs']);

$chatBot->name('Juks')
    ->behavior('You are the advisor of the JuksShoes shop. Two sentences max.')
    ->allowedTopics(['shoes', 'orders', 'delivery'])
    ->refusalMessage('Sorry, I only answer questions about JuksShoes.')
    ->strict();                                   // answer only from the documents

return $chatBot->ask('How much is delivery to Switzerland?')->toArray();
```

---

## Contents

1. [Requirements and installation](#requirements-and-installation)
2. [Quick start](#quick-start)
3. [What an answer looks like](#what-an-answer-looks-like)
4. [Configure the bot](#configure-the-bot)
5. [Answer from your documents (RAG)](#answer-from-your-documents-rag)
6. [Search by meaning (embeddings)](#search-by-meaning-embeddings)
7. [Guards: refuse before calling the API](#guards-refuse-before-calling-the-api)
8. [Save conversations](#save-conversations)
9. [Streaming](#streaming)
10. [Production](#production)
11. [Errors](#errors)
12. [Strategies: replace any part](#strategies-replace-any-part)
13. [Examples](#examples)
14. [Security](#security)
15. [Limits](#limits)
16. [Project structure and docs](#project-structure-and-docs)
17. [Testing](#testing)

---

## Requirements and installation

- PHP **8.4+** with `curl` and `mbstring`
- `psr/log` (installed automatically, interfaces only)
- Optional:

| For | Install |
|---|---|
| Saving conversations in a database | `pdo` + `pdo_mysql`, `pdo_pgsql` or `pdo_sqlite` |
| Reading PDF files | `composer require smalot/pdfparser`, **or** the `pdftotext` program (poppler) |
| Searching vectors inside PostgreSQL | `pdo_pgsql` and the `vector` extension (pgvector) |

```bash
composer require juksgraphic/chatbot
```

The library never reads `.env` and never stores keys: your app passes the key to the HTTP client.

## Quick start

```php
use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Http\CurlHttpClient;

$chatBot = new ChatBot(
    model:   'gpt-oss-120b',                                   // or a ModelOptions object
    baseUrl: BaseUrl::Cerebras,                                // or any URL string
    client:  new CurlHttpClient(apiKey: getenv('CEREBRAS_API_KEY')),
    files:   [__DIR__.'/docs'],                                // optional: files or folders
);

$chatBot->ask('My name is Kingsley.');
$answer = $chatBot->ask('What is my name?');                   // the bot remembers

$answer->content;           // "Your name is Kingsley."
$chatBot->questions();      // ['My name is Kingsley.', 'What is my name?']
$chatBot->answers();        // every answer as an array
```

> **Reasoning models** (`gpt-oss-120b`, `qwen-3...`) think before answering and use tokens for it.
> Keep `maxTokens(800)` or more, or the answer may be empty (`truncated: true`).

## What an answer looks like

`$answer->toArray()` (or each item of `$chatBot->answers()`):

```json
{
    "question": "How much is delivery to Switzerland?",
    "answer": "Delivery to Switzerland costs 12 € and takes 7 working days.",
    "refused": false,
    "refusalReason": null,
    "sources": [{ "file": "faq.md", "chunk": 0, "excerpt": "## Delivery ...", "score": 3.5712 }],
    "model": "gpt-oss-120b",
    "usage": { "promptTokens": 770, "completionTokens": 114, "totalTokens": 884 },
    "truncated": false,
    "createdAt": "2026-12-18T22:02:48+00:00"
}
```

- `refused` / `refusalReason`: see [guards](#guards-refuse-before-calling-the-api). A refusal has `usage` 0 when no API was called.
- `sources`: the document extracts the answer is based on (show them as "Sources" in your UI).
- `truncated`: the answer was cut by `maxTokens`.

## Configure the bot

```php
$chatBot
    ->name('Juks')                                         // default "Assistant"
    ->behavior('Be warm and short. Never promise discounts.')
    ->language('fr')                                       // null = same language as the user
    ->allowedTopics(['shoes', 'orders', 'delivery'])       // only these
    ->forbiddenTopics(['politics', 'medical advice'])      // never these
    ->refusalMessage('Sorry, I only answer questions about JuksShoes.')
    ->strict()                                             // only from the documents
    ->temperature(0.3)
    ->maxTokens(800)
    ->historyLimit(10);                                    // past answers sent to the model

$chatBot->systemPrompt('How much is delivery?');           // the exact instructions sent
```

Save the settings anywhere (database, JSON file) and load them back. Unknown keys are refused:

```php
$settings = $chatBot->config();       // ['persona' => [...], 'scope' => [...], 'options' => [...], 'historyLimit' => 10]
$chatBot->configure($settings);
```

Value objects can be used directly: `Persona`, `Scope`, `ModelOptions` (`topP`, `stop`, `seed`...).
Known base URLs: `BaseUrl::Cerebras`, `OpenAI`, `Mistral`, `Gemini`, `Ollama`.
Details: [`src/Config`](src/Config/README.md), [`src/Prompt`](src/Prompt/README.md).

## Answer from your documents (RAG)

Before each question, the bot searches your files and sends the best extracts to the model.

```php
$chatBot = new ChatBot($model, BaseUrl::Cerebras, $client, files: [__DIR__.'/docs']);   // folders are read recursively
$chatBot->addFile(__DIR__.'/extra/returns.md');
$chatBot->addText('The Paris shop is closed on Mondays.', 'shops');
$chatBot->topK(4);                                          // extracts per question (1 to 20)

$chatBot->search('delivery to Switzerland');                // see what would be sent, no chat call
```

| File | Read as |
|---|---|
| `.md`, `.markdown`, `.txt`, `.text` | text (UTF-8, old Windows encodings converted) |
| `.json` | `key: value` lines, one paragraph per list item (good for product lists) |
| `.pdf` | text, one paragraph per page: `$chatBot->addLoader(new PdfLoader)` **before** adding PDF files |

- Documents are cut into chunks of about 1000 characters, by paragraph, keeping Markdown titles.
- Default search: **BM25 keywords**, free, no external service. It needs the same words as the documents:
  use [embeddings](#search-by-meaning-embeddings) for synonyms and other languages.
- **Strict mode** (`strict()`): the model answers only from the extracts; with no extract, the bot refuses
  without calling the API.

Details: [`src/Rag`](src/Rag/README.md), [`src/Rag/Loaders`](src/Rag/Loaders/README.md).

## Search by meaning (embeddings)

Embeddings find "When will my parcel arrive?" in "Delivery takes 3 to 5 days", with no shared word.
**Cerebras has no embeddings API**: use another provider, with its own client and key.

```php
use Juksgraphic\ChatBot\Embeddings\OpenAiCompatibleEmbedder;
use Juksgraphic\ChatBot\Embeddings\PdoVectorStore;

$embedder = new OpenAiCompatibleEmbedder(BaseUrl::Gemini, new CurlHttpClient(apiKey: $geminiKey), 'gemini-embedding-001');

$chatBot->embeddings($embedder, (new PdoVectorStore($pdo))->createTable());   // keywords + meaning
```

| Provider | Base URL | Model |
|---|---|---|
| OpenAI | `BaseUrl::OpenAI` | `text-embedding-3-small` |
| Mistral | `BaseUrl::Mistral` | `mistral-embed` |
| Google Gemini | `BaseUrl::Gemini` | `gemini-embedding-001` |
| Ollama (local, free) | `BaseUrl::Ollama` | `nomic-embed-text` |

The **search strategy** decides how documents are found:

```php
$chatBot->useRetriever(new KeywordRetriever);                                    // default: words (BM25)
$chatBot->useRetriever(new EmbeddingRetriever($embedder, $store, minScore: 0.6)); // meaning only
$chatBot->useRetriever(new HybridRetriever([new KeywordRetriever, new EmbeddingRetriever($embedder, $store)]));
```

- Each chunk is embedded **once**: vectors are cached in a store (`InMemoryVectorStore`, `JsonFileVectorStore`,
  `PdoVectorStore`, `PgVectorStore`). A changed text or another model gets new vectors automatically.
- Each question costs one small embeddings call.
- `minScore` (default 0.3) depends on the model: check scores with `$chatBot->search()`. Gemini gives high
  cosines, try 0.6.
- `PgVectorStore` ranks inside PostgreSQL: vectors are never loaded into PHP (for tens of thousands of chunks).

Details: [`src/Embeddings`](src/Embeddings/README.md).

## Guards: refuse before calling the API

Guards check each question **before** the chat API. A refused question gets `refusalMessage` at once,
with `refused: true`, a `refusalReason` and **0 tokens**.

| Reason | Guard | When |
|---|---|---|
| `too_long` | `QuestionLengthGuard` (default 4000 chars) | huge pasted text |
| `forbidden_topic` | `ForbiddenTopicsGuard` | every word of a forbidden topic is in the question |
| `no_source` | `NoSourceGuard` | strict mode and no document matches |
| `off_topic` | `ClassifierGuard` (opt-in) | a model judged the question off topic, **by meaning** |
| `model` | – | the model itself replied with the refusal message |

```php
$chatBot->useClassifier();                     // "elections" refused like "politics" (one small call)
$chatBot->check('Who should I vote for?');     // GuardResult, without asking
$chatBot->addGuard(new MyGuard);               // your own rule: implement GuardInterface
$chatBot->useGuards();                         // disable all guards
```

Refused answers are saved and shown, but **never sent back to the model** in the history, so a blocked
prompt injection cannot come back. Details: [`src/Guard`](src/Guard/README.md).

## Save conversations

### Logged-in users: database

```php
use Juksgraphic\ChatBot\Storage\PdoStore;

$store = new PdoStore($pdo, ownerId: $user->id);   // MySQL / MariaDB, PostgreSQL, SQLite
$store->createTables();                            // once (tables chatbot_conversations, chatbot_answers)

$chatBot->store($store)->ask('I want running shoes, size 43.');
$id = $chatBot->conversationId();                  // send it to the front-end

// Next request
$chatBot->store($store)->conversation($id)->ask('Which size did I give you?');

$chatBot->conversations();        // sidebar: [['id' => ..., 'title' => ..., 'answers' => 2, 'updatedAt' => ...]]
$chatBot->deleteConversation();
```

Each owner only sees their own conversations; loading another owner's id fails.

### Guests: the browser (`localStorage`)

PHP cannot write to the browser. The front-end keeps the conversation and sends it back:

```php
$chatBot->import($request['conversation']);        // validated: bad data throws ConfigurationException
$answer = $chatBot->ask($request['question']);

return ['answer' => $answer->toArray(), 'conversation' => $chatBot->export()];
// front-end: localStorage.setItem('chat', JSON.stringify(reply.conversation))
```

Details: [`src/Storage`](src/Storage/README.md), [`src/Conversation`](src/Conversation/README.md).

## Streaming

`askStream()` gives the text piece by piece, then returns and saves the full `Answer` like `ask()`.
Send the pieces as Server-Sent Events:

```php
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');

$answer = $chatBot->askStream($question, function (string $text) {
    echo "event: text\ndata: ".json_encode(['text' => $text])."\n\n";
    flush();
});

echo "event: done\ndata: ".json_encode(['answer' => $answer->toArray()])."\n\n";
```

A refusal arrives as one piece. See [`examples/web`](examples/web) for a browser that reads the stream.

## Production

```php
use Juksgraphic\ChatBot\Http\RetryingHttpClient;
use Juksgraphic\ChatBot\Rag\FileIndexCache;
use Juksgraphic\ChatBot\Events\{ChatEvent, Event};

$client = new RetryingHttpClient(new CurlHttpClient(apiKey: $key), retries: 2);   // 408, 429, 5xx, network

$chatBot = new ChatBot('gpt-oss-120b', BaseUrl::Cerebras, $client, [__DIR__.'/docs']);
$chatBot
    ->indexCache(new FileIndexCache(__DIR__.'/storage/chatbot'))    // files cut only when they change
    ->logger($monolog)                                                // any PSR-3 logger
    ->on(Event::Answered, function (ChatEvent $event) use ($stats) {  // hook
        $stats->add($event->answer->usage->totalTokens, $event->durationMs);
    });
```

| Tool | What it does |
|---|---|
| `RetryingHttpClient` | Retries temporary errors with a doubling wait (0.5 s, 1 s...), follows `Retry-After` |
| `logger()` | debug / info / notice / warning / error with tokens, duration, refusal reason. **No question text** unless `logContent: true` |
| `on()` | Hooks: `Asking`, `Searched`, `Refused`, `Answered`, `Failed` |
| `indexCache()` | Keeps cut documents between requests; the key changes when a file or a setting changes |

**Costs.** Each answered question = one chat call (system prompt + extracts + history + question).
Lower it with `topK()`, `historyLimit()` and short documents. Refusals by guards cost nothing.
Add rate limiting per user in your app (example: Laravel `throttle`).

Details: [`src/Http`](src/Http/README.md), [`src/Events`](src/Events/README.md).

## Errors

Every error extends `ChatBotException`: one `catch` is enough.

```
ChatBotException
├── ConfigurationException      bad setting, empty question, invalid import data
├── ConnectionException         no response (network, timeout)
├── StorageException            database or cache file error, unknown or foreign conversation
├── DocumentLoadException       missing, unsupported or unreadable document
├── EmbeddingException          vectors of different sizes
└── ApiException                the API answered with an error ($statusCode, $responseBody)
    ├── AuthenticationException     401 / 403: wrong API key
    └── RateLimitException          429 ($retryAfter seconds)
```

Show your users a generic message and log the details: API bodies may contain internal information.
Details: [`src/Exceptions`](src/Exceptions/README.md).

## Strategies: replace any part

Every replaceable part is an interface in [`src/Contracts`](src/Contracts/README.md):

| Interface | Question it answers | Included |
|---|---|---|
| `HttpClientInterface` / `StreamingHttpClientInterface` | How is the request sent? | `CurlHttpClient`, `RetryingHttpClient`, `FakeHttpClient` (tests) |
| `ProviderInterface` / `StreamingProviderInterface` | Which API format? | `OpenAiCompatibleProvider` |
| `PromptBuilderInterface` | How are the instructions written? | `SystemPromptBuilder` |
| `ConversationStoreInterface` | Where is the history saved? | `InMemoryStore`, `PdoStore` |
| `DocumentLoaderInterface` | How is a file type read? | `TextLoader`, `JsonLoader`, `PdfLoader` |
| `PdfExtractorInterface` | How is text taken out of a PDF? | `PdfParserExtractor`, `PdftotextExtractor` |
| `ChunkerInterface` | How are documents cut? | `ParagraphChunker` |
| `RetrieverInterface` | How are extracts found? | `KeywordRetriever`, `EmbeddingRetriever`, `HybridRetriever` |
| `EmbedderInterface` | Which service makes vectors? | `OpenAiCompatibleEmbedder` |
| `VectorStoreInterface` / `SearchableVectorStoreInterface` | Where are vectors kept? | `InMemoryVectorStore`, `JsonFileVectorStore`, `PdoVectorStore`, `PgVectorStore` |
| `IndexCacheInterface` | Where are cut documents kept? | `FileIndexCache`, `InMemoryIndexCache` |
| `GuardInterface` | May this question reach the model? | length, forbidden topics, no source, classifier |

```php
$chatBot->useProvider($myProvider);          // e.g. a provider for another API format
$chatBot->usePromptBuilder($myPrompt);
$chatBot->knowledge(new KnowledgeBase(loaders: [...], chunker: new ParagraphChunker(600, 80)));
```

The full `ChatBot` method list is in [`src/README.md`](src/README.md).

## Examples

| Example | Shows |
|---|---|
| [`examples/web`](examples/web) | A plain PHP JSON API (`api.php`), a streaming endpoint (`stream.php`) and a small demo page with `localStorage` |
| [`examples/laravel`](examples/laravel) | A Laravel controller: database history for users, `localStorage` for guests, streaming, conversation list |
| `examples/step2-provider.php` ... `step10-options.php` | One script per feature: provider, chat, persona, storage, RAG, guards, embeddings, production, options |

```bash
cp .env.example .env                         # put your keys in .env (git-ignored)
php -S 127.0.0.1:8000 -t examples/web        # then open http://127.0.0.1:8000
php examples/step6-rag.php
```

Details: [`examples/README.md`](examples/README.md).

## Security

- **API keys**: given to `CurlHttpClient` only; never logged, never in answers or exports.
- **Prompt injection**: guards and the classifier treat the question as data; refused questions are
  never sent back to the model; strict mode limits answers to your documents. No defense is perfect:
  never put secrets in documents or prompts.
- **Personal data**: logs contain no question text by default. Conversations are stored per owner.
- **Guest history** comes from the browser: `import()` validates its shape, but a user can edit their own history.
- **SQL**: prepared statements everywhere; table prefixes are checked.
- **Costs**: rate-limit the chat endpoint per user or IP.

## Limits

- Keyword search needs shared words; use embeddings for synonyms and other languages.
- The search uses the current question only: a follow-up like "and the price?" may find fewer extracts.
- Classifier tokens are not counted in `Answer::$usage` (it counts the chat call only).
- Scanned PDFs (images) need OCR first; Word files are not read.
- `PgVectorStore` is unit-tested but was not run against a real PostgreSQL in this project: run
  `vendor/bin/pest --group=pgsql` on your server first.

## Project structure and docs

```
src/
├── ChatBot.php     the facade: the only class most apps need
├── Config/         Persona, Scope, ModelOptions, BaseUrl
├── Contracts/      every strategy interface
├── Conversation/   Message, Answer, Conversation, MessageBuilder
├── Embeddings/     embedder, embedding retriever, vector stores
├── Events/         hooks and the PSR-3 log listener
├── Exceptions/     ChatBotException and its children
├── Guard/          guards and the guard chain
├── Http/           cURL, retrying and fake clients
├── Prompt/         system prompt builder
├── Providers/      OpenAI-compatible provider, streaming
├── Rag/            knowledge base, loaders, chunker, keyword and hybrid search, index cache
└── Storage/        memory and PDO stores
tests/              Pest tests (mirrors src/)
examples/           runnable examples
architecture.docx   class dependencies, folder by folder
```

Every folder has a `README.md` explaining how it works.

**Design rules:** one job per class (SRP) · every replaceable part is an interface (Strategy) ·
`final` classes, `readonly` value objects with `with...()` copies · invalid values fail fast ·
arrays out (`toArray()`) · one base exception.

## Testing

```bash
composer test                     # 470+ tests, no real API call, no database needed
composer format                   # Laravel Pint

cp .env.example .env              # real services, each group skipped without its keys:
vendor/bin/pest --group=live      # Cerebras (+ embeddings with EMBEDDINGS_*)
vendor/bin/pest --group=mysql     # MySQL / MariaDB (CHATBOT_TEST_MYSQL_*)
vendor/bin/pest --group=pgsql     # PostgreSQL + pgvector (CHATBOT_TEST_PGSQL_*)
```

In your own tests, use `FakeHttpClient` (`FakeHttpClient::response()`, `FakeHttpClient::sse()`) and
`InMemoryStore`: no network, no cost.

## Changelog

See [CHANGELOG](CHANGELOG.md).

## Credits

- [Kingsley](https://github.com/juksgraphic-LLC)

## License

The MIT License (MIT). See [License File](LICENSE.md).
