# Rag

**Retrieval-Augmented Generation**: before each question, the bot searches your documents and sends
the best extracts to the model. The model answers **from your facts**, not from its general knowledge.

```
files ──► Loaders ──► Document ──► ParagraphChunker ──► Chunk[] ──► Retriever (index)
                                                                         │
question ─────────────────────────────────────────────────────► retrieve(question)
                                                                         │
                                                              Source[] (best extracts + score)
                                                                         │
                                                  SystemPromptBuilder "# Context" section ──► model
```

| File | Responsibility |
|---|---|
| `KnowledgeBase.php` | Entry point: add files / folders / text, index, `search()` |
| `Loaders/` | Read a file type into a `Document` (see [`Loaders/README.md`](Loaders/README.md)) |
| `ParagraphChunker.php` | Cut a document into chunks of about 1000 characters |
| `Tokenizer.php` | Turn text into search words (lowercase, no accents, no stop words, no plural) |
| `KeywordRetriever.php` | BM25 keyword search over the chunks (default retriever) |
| `HybridRetriever.php` | Mixes several retrievers (keywords + embeddings) with Reciprocal Rank Fusion |
| `Document.php` | Full text of one file (`source`, `content`) |
| `Chunk.php` | A piece of a document (`source`, `index`, `text`) |
| `Source.php` | A chunk found for a question, with its `score`; exported in answers |
| `FileIndexCache.php`, `InMemoryIndexCache.php` | Keep chunks between requests (`IndexCacheInterface`) |

## Use it through ChatBot

```php
$chatBot = new ChatBot($model, BaseUrl::Cerebras, $client, files: [
    __DIR__.'/docs',             // a folder: every .md, .txt, .json inside (sub-folders too)
    __DIR__.'/extra/promo.md',   // or a single file
]);

$chatBot->addFile(__DIR__.'/cgv.txt');                    // later
$chatBot->addText('The Lyon shop closes at 19:30.', 'lyon');  // text without a file
$chatBot->topK(4);                                        // extracts per question (1 to 20, default 4)
$chatBot->strict();                                       // answer ONLY from the documents

$answer = $chatBot->ask('How much is delivery to Switzerland?');
$answer->sources;               // list<Source>
$answer->toArray()['sources'];  // [['file' => 'faq.md', 'chunk' => 0, 'excerpt' => '...', 'score' => 3.57]]

$chatBot->search('delivery');                 // test the search without calling the API
$chatBot->systemPrompt('delivery?');          // see the prompt with its # Context section
```

Missing or unsupported files throw `DocumentLoadException` **in the constructor** (fail fast).
Files are **read lazily**, on the first question.

## Strict mode

| | Not strict (default) | `strict()` |
|---|---|---|
| Extracts found | Uses them first | Uses **only** them |
| Nothing found | May use general knowledge, but must not invent prices, dates, stock, policies | Replies with the **refusal message** |

## Chunks (ParagraphChunker)

- Paragraphs (separated by a blank line) are packed into chunks of about `maxChars` (default 1000).
- A paragraph that is too long is cut by sentences, then by words.
- Each chunk **keeps its Markdown title** (`## Delivery`), so search knows the topic of a paragraph.
- Each new chunk starts with the end of the previous one (`overlap`, default 100 chars, marked `…`),
  so a fact on the border is not lost.

```php
new ParagraphChunker(maxChars: 600, overlap: 80);
```

## Search (KeywordRetriever, BM25)

BM25 is the classic search engine formula. A chunk scores higher when it contains:

- **rare** words of the question (a word found in every chunk is worth little),
- these words **several times** (with a limit),
- in a **short** chunk.

Before comparing, the `Tokenizer` cleans words: `Délais` → `delai`, `chaussures` → `chaussure`,
and drops small words (`le`, `de`, `the`, `what`...). Only chunks with a score above 0 are returned.

**Limits** (embeddings fix the first two, see [`Embeddings/`](../Embeddings/README.md)):

- No synonyms: "coûte" does not match "prix", "colis" does not match "livraison".
- No translation: an English question does not find a French document.
- The search uses the **current question only**: a follow-up like "and the price?" may find nothing.

The score has no fixed scale: compare scores for the same question only.

## Choose the search strategy

`RetrieverInterface` decides **how** chunks are found. Three choices:

| Retriever | Finds | Cost | Score |
|---|---|---|---|
| `KeywordRetriever` (default) | same words (BM25) | free, no API | BM25, from 0 |
| `Embeddings\EmbeddingRetriever` | same **meaning**, synonyms, other languages | 1 embeddings call per question + each chunk once | cosine, 0.3 to 1 |
| `HybridRetriever` | both: exact names **and** meaning | same as embeddings | RRF, about 0.01 to 0.03 per retriever |

```php
$chatBot->useRetriever(new KeywordRetriever);                                   // keywords only
$chatBot->useRetriever(new EmbeddingRetriever($embedder, $store));              // meaning only
$chatBot->useRetriever(new HybridRetriever([new KeywordRetriever, new EmbeddingRetriever($embedder, $store)]));

$chatBot->embeddings($embedder, $store);   // shortcut for the hybrid line above
```

Changing the retriever re-indexes the chunks on the next search.

### How HybridRetriever mixes results

Scores of different retrievers cannot be compared (BM25 `7.2` vs cosine `0.61`), so it uses
**ranks** only: each retriever gives `1 / (60 + rank)` to its results, and the totals are sorted.
A chunk found by both retrievers goes up. Each retriever is asked for `max(limit × 3, 10)` results first.
Because RRF scores are small, use `NoSourceGuard(minScore)` with care in hybrid mode.

## Custom parts (strategies)

```php
use Juksgraphic\ChatBot\Rag\KnowledgeBase;

$knowledge = new KnowledgeBase(
    loaders: [new TextLoader, new JsonLoader, new MyPdfLoader],   // DocumentLoaderInterface
    chunker: new ParagraphChunker(600, 80),                       // ChunkerInterface
    retriever: new KeywordRetriever,                              // RetrieverInterface
);
$knowledge->add(__DIR__.'/docs');

$chatBot->knowledge($knowledge);   // null removes the knowledge base
```

## Performance

PHP forgets everything after each request. Without a cache, the files are read and cut
**once per request**: a few milliseconds for a few dozen pages.

### Index cache (IndexCacheInterface)

With a cache, files are read and cut **only when they change**:

```php
$chatBot->indexCache(new FileIndexCache(__DIR__.'/storage/chatbot'));   // folder must exist
// or: new KnowledgeBase(cache: new FileIndexCache($dir))
```

| Class | Keeps chunks in |
|---|---|
| `FileIndexCache` | one JSON file per fingerprint, `chunks-<key>.json` (written to a temp file, then renamed) |
| `InMemoryIndexCache` | PHP memory (tests, long-running workers); counts `hits` |

The key is `KnowledgeBase::fingerprint()`, a hash of: each file path, date and size, each added text,
the chunker and its settings, the loaders, and `KnowledgeBase::CACHE_VERSION`. Change any of them and
the next request reads the files again. A damaged cache file counts as missing.

- Old cache files are not deleted: call `$cache->clear()` after big changes.
- A file edited twice in the same second with the same size keeps its old key: call `clear()` if needed.
- The search index itself (BM25) is rebuilt from the chunks: fast. Embedding vectors have their own
  cache (`VectorStoreInterface`, see [`Embeddings/`](../Embeddings/README.md)).
