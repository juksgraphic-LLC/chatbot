# Contracts

Interfaces only. Each interface is a **strategy**: a part of the bot you can replace
without changing the rest of the code.

| Interface | Question it answers | Implementations |
|---|---|---|
| `HttpClientInterface` | **How** is the HTTP request sent? | `Http\CurlHttpClient`, `Http\FakeHttpClient` |
| `ProviderInterface` | **Which API** do we talk to, and in which format? | `Providers\OpenAiCompatibleProvider` |
| `PromptBuilderInterface` | **How** is the system prompt written from `Persona` + `Scope` + found extracts? | `Prompt\SystemPromptBuilder` |
| `ConversationStoreInterface` | **Where** are conversations saved? | `Storage\InMemoryStore`, `Storage\PdoStore` |
| `DocumentLoaderInterface` | **How** is a file type read? | `Rag\Loaders\TextLoader`, `Rag\Loaders\JsonLoader` |
| `ChunkerInterface` | **How** is a document cut into chunks? | `Rag\ParagraphChunker` |
| `RetrieverInterface` | **How** are relevant chunks found? | `Rag\KeywordRetriever` (BM25), `Embeddings\EmbeddingRetriever`, `Rag\HybridRetriever` |
| `EmbedderInterface` | **How** is a text turned into a vector? | `Embeddings\OpenAiCompatibleEmbedder` |
| `VectorStoreInterface` | **Where** are computed vectors cached? | `Embeddings\InMemoryVectorStore`, `Embeddings\JsonFileVectorStore`, `Embeddings\PdoVectorStore` |
| `IndexCacheInterface` | **Where** are cut chunks kept between requests? | `Rag\FileIndexCache`, `Rag\InMemoryIndexCache` |
| `StreamingHttpClientInterface` | **Can** the client give the body piece by piece? | `Http\CurlHttpClient`, `Http\FakeHttpClient`, `Http\RetryingHttpClient` |
| `StreamingProviderInterface` | **Can** the provider stream the reply? | `Providers\OpenAiCompatibleProvider` |
| `PdfExtractorInterface` | **How** is text taken out of a PDF? | `Rag\Loaders\PdfParserExtractor`, `Rag\Loaders\PdftotextExtractor` |
| `SearchableVectorStoreInterface` | **Can** the vector store rank by itself? | `Embeddings\PgVectorStore` |
| `GuardInterface` | **May** this question reach the model? | `Guard\QuestionLengthGuard`, `Guard\ForbiddenTopicsGuard`, `Guard\NoSourceGuard`, `Guard\ClassifierGuard`, `Guard\GuardChain` |

Logging and hooks use PSR-3 and `src/Events`, not interfaces here.

## How the two strategies work together

```
ProviderInterface                HttpClientInterface
(knows URL + JSON format)  ──►   (only moves bytes)   ──►  API
        ▲                                │
        └────────── HttpResponse ◄───────┘
```

- The **client** sends a JSON POST and returns an `HttpResponse`, **even for 4xx / 5xx**.
  It throws only when there is no response at all (network error, timeout).
- The **provider** builds the URL and body, then reads the response. It turns error statuses
  into exceptions and the JSON into a `ChatResponse`.

This split keeps each class small (SRP). The same provider works with cURL, Guzzle or a fake client,
and the same client works with any provider.

## Write your own client

```php
use Juksgraphic\ChatBot\Contracts\HttpClientInterface;
use Juksgraphic\ChatBot\Http\HttpResponse;

final class GuzzleHttpClient implements HttpClientInterface
{
    public function __construct(private \GuzzleHttp\Client $guzzle, private string $apiKey) {}

    public function post(string $url, array $headers, array $body): HttpResponse
    {
        $response = $this->guzzle->post($url, [
            'json' => $body,
            'headers' => ['Authorization' => "Bearer {$this->apiKey}", ...$headers],
            'http_errors' => false,   // never throw on 4xx / 5xx
        ]);

        return new HttpResponse($response->getStatusCode(), (string) $response->getBody(),
            array_map(fn ($values) => implode(', ', $values), $response->getHeaders()));
    }
}
```

## Swap a strategy in ChatBot

```php
$chatBot->useProvider(new MyProvider);            // ProviderInterface
$chatBot->usePromptBuilder(new MyPromptBuilder);  // PromptBuilderInterface
$chatBot->store(new MyStore);                     // ConversationStoreInterface
$chatBot->knowledge(new KnowledgeBase($loaders, $chunker, $retriever));  // RAG strategies
new ChatBot($model, $baseUrl, new MyHttpClient);  // HttpClientInterface
```

## Rules

- A client **never** throws on an HTTP error status. That is the provider's job.
- A client throws `ConnectionException` when no response is received.
- Rule checked by `ArchTest`: everything in this folder is an interface.
