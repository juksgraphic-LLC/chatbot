# src

Source code of `juksgraphic/chatbot`. Namespace root: `Juksgraphic\ChatBot`.

Each folder has **one job** (Single Responsibility Principle) and its own `README.md`.

## ChatBot.php (the facade)

`ChatBot` is the only class most users need. It does no real work itself: it **wires the parts
together** (options, provider, message builder, conversation) and gives a simple API.

```php
$chatBot = new ChatBot($model, $baseUrl, $client, $files);   // $files: knowledge files or folders
```

| Method | Returns | What it does |
|---|---|---|
| `ask(string $question)` | `Answer` | Runs the guards, then sends the question with the history, saves the answer |
| `askStream(string $question, callable $onText)` | `Answer` | Same as `ask()`, but `$onText` gets each piece of text as it arrives |
| `answers()` | `list<array>` | Every answer as `Answer::toArray()` |
| `questions()` | `list<string>` | Every question asked |
| `lastAnswer()` | `?Answer` | Latest answer |
| `history()` | `Conversation` | Full history object (id, answers...) |
| `reset()` | `self` | Starts a new empty conversation (new id) |
| `temperature(float)` | `self` | Changes the temperature |
| `maxTokens(int)` | `self` | Changes the longest answer |
| `historyLimit(int)` | `self` | How many past answers the model sees (default 10) |
| `useOptions(ModelOptions)` | `self` | Replaces all model options |
| `useProvider(ProviderInterface)` | `self` | Replaces the API provider (strategy) |
| `name(string)` | `self` | Bot name (default `Assistant`) |
| `behavior(string)` | `self` | Tone, style, rules |
| `language(?string)` | `self` | Force the answer language, `null` = same as the user |
| `persona(Persona)` | `self` | Replaces name, behavior and language at once |
| `allowedTopics(array)` | `self` | Only topics the bot answers |
| `forbiddenTopics(array)` | `self` | Topics the bot must refuse |
| `refusalMessage(string)` | `self` | Exact text used to refuse |
| `strict(bool)` | `self` | Answer only from documents; refuse when they do not know |
| `scope(Scope)` | `self` | Replaces all topic settings at once |
| `usePromptBuilder(PromptBuilderInterface)` | `self` | Replaces the prompt writer (strategy) |
| `configure(array)` | `self` | Applies settings from an array (merged with current ones) |
| `config()` | `array` | Exports `persona`, `scope`, `options`, `historyLimit` |
| `systemPrompt(?string)` | `string` | The system prompt; with a question, includes its `# Context` |
| `store(ConversationStoreInterface)` | `self` | Saves the conversation after every answer (strategy) |
| `conversation(string $id)` | `self` | Continues a saved conversation (needs a store) |
| `conversationId()` | `string` | Current conversation id (send it to the front-end) |
| `conversations()` | `list<array>` | Saved conversations, newest first: `id`, `title`, `answers`, `updatedAt` |
| `deleteConversation()` | `self` | Deletes the current conversation from the store, starts a new one |
| `export()` | `array` | The conversation as an array (for `localStorage`) |
| `import(array)` | `self` | Restores a conversation from `export()` data (validated) |
| `options()` | `ModelOptions` | Current options |
| `files()` | `array<string, string>` | Knowledge files: label => path |
| `addFile(string)` | `self` | Adds a knowledge file or folder |
| `addText(string, string)` | `self` | Adds knowledge as plain text, with a label |
| `addLoader(DocumentLoaderInterface)` | `self` | Reads one more file type, like `PdfLoader` (call it before `addFile()`) |
| `knowledge(?KnowledgeBase)` | `self` | Replaces the knowledge base (custom loaders, chunker, retriever), `null` removes it |
| `knowledgeBase()` | `?KnowledgeBase` | Current knowledge base |
| `topK(int)` | `self` | Extracts sent per question (1 to 20, default 4) |
| `search(string)` | `list<Source>` | Searches the documents without the chat API (embeddings API only with embeddings) |
| `useRetriever(RetrieverInterface)` | `self` | How documents are searched: keywords (default), embeddings or hybrid (strategy) |
| `embeddings(EmbedderInterface, ?VectorStoreInterface, bool $hybrid = true)` | `self` | Shortcut: search by meaning, mixed with keywords by default |
| `indexCache(?IndexCacheInterface)` | `self` | Keeps cut documents between requests (strategy), `null` stops it |
| `on(Event, callable)` | `self` | Runs your code at a moment of `ask()` (hook) |
| `logger(LoggerInterface, bool $logContent = false)` | `self` | Writes every event to a PSR-3 logger; texts only with `logContent` |
| `events()` | `EventDispatcher` | The listeners (`onAll()`, `count()`, `clear()`) |
| `check(string)` | `GuardResult` | Runs the guards only: no chat call, no history (a classifier still calls its model) |
| `guards()` | `list<GuardInterface>` | Active guards, in order |
| `addGuard(GuardInterface)` | `self` | Adds a guard after the current ones (strategy) |
| `useGuards(GuardInterface ...)` | `self` | Replaces all guards; no argument disables them |
| `useClassifier(string\|ModelOptions\|null $model = null, bool $failOpen = true)` | `self` | Adds a `ClassifierGuard`: refuses off-topic questions by meaning (one small call) |

Rules:

- An empty question throws `ConfigurationException` **before** any API call.
- If the API fails, the exception goes up and the question is **not** added to the history.
- Every request starts with the **system prompt** (see [`Prompt/`](Prompt/README.md)).
- `configure()` refuses unknown keys, so a typo in a saved config is caught at once.
- With a store, the conversation is saved after each answer. `import()` does not save until the next question.
- With documents, `ask()` searches them first and returns the extracts in `Answer::$sources`.
- Guards run before the API: a refused question gets `refusalMessage` with **0 tokens**,
  `refused: true` and a `refusalReason` (see [`Guard/`](Guard/README.md)).
- If the model itself replies with `refusalMessage`, the answer is marked refused with reason `model`.
- Refused answers stay in the history and the store, but are **never sent back to the model**.
- Guards run **before** the search (without sources) and again after it: a forbidden topic costs no search at all.
- With embeddings, the question is embedded during the search (one small embeddings call).
- Events: `Asking` → `Searched` → `Refused` → `Answered`, or `Failed` before the error is thrown (see [`Events/`](Events/README.md)).

| Folder | Job |
|---|---|
| [`Config/`](Config/README.md) | Bot identity, scope, model settings, base URLs |
| [`Exceptions/`](Exceptions/README.md) | All library errors |
| [`Contracts/`](Contracts/README.md) | Interfaces for every strategy |
| [`Http/`](Http/README.md) | HTTP clients (cURL, fake) and `HttpResponse` |
| [`Providers/`](Providers/README.md) | OpenAI-compatible API format, `ChatResponse`, `Usage` |
| [`Conversation/`](Conversation/README.md) | Messages, answers, history, message builder |
| [`Prompt/`](Prompt/README.md) | System prompt builder |
| [`Storage/`](Storage/README.md) | Where history is saved (memory, database) |
| [`Rag/`](Rag/README.md) | Documents: loaders, chunks, BM25 search, sources |
| [`Guard/`](Guard/README.md) | Refuse questions before calling the API |
| [`Events/`](Events/README.md) | Hooks on `ask()` and the PSR-3 log listener |
| [`Embeddings/`](Embeddings/README.md) | Search by meaning: embedder, vector stores, embedding retriever |

## Dependency rule

`Config` and `Exceptions` depend on nothing else.
`Contracts` uses `Config` and the data objects `Http\HttpResponse`, `Providers\ChatResponse`, `Rag\Chunk`, `Rag\Source` and `Guard\GuardResult`.
`Embeddings` uses `Rag` data objects; `Rag` never uses `Embeddings`.
`Http` and `Providers` implement `Contracts`.
Higher folders may use lower ones, never the reverse.
See `architecture.docx` at the project root for the full dependency map.
