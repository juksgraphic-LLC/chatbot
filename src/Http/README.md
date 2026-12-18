# Http

Implementations of `Contracts\HttpClientInterface`, and the response object they return.

| File | Responsibility |
|---|---|
| `HttpResponse.php` | Raw response: status, body, headers. Can decode the body as JSON. |
| `CurlHttpClient.php` | Real client using the PHP cURL extension. Holds the **API key**. |
| `FakeHttpClient.php` | Test client: returns prepared responses, records requests, no network. |
| `RetryingHttpClient.php` | Decorator: wraps any client and retries temporary errors. |

All three implement `StreamingHttpClientInterface`: `stream($url, $headers, $body, $onData)` gives
the body piece by piece. **Only 2xx bodies are streamed**; an error body is returned whole, so the
provider can throw the right exception and a retry never repeats text. `FakeHttpClient::sse(['Bon', 'jour'])`
builds a streamed chat reply, given in 7-byte pieces like a real network.

## CurlHttpClient

```php
use Juksgraphic\ChatBot\Http\CurlHttpClient;

$client = new CurlHttpClient(
    apiKey: getenv('CEREBRAS_API_KEY'),   // sent as "Authorization: Bearer ..."; null for none (local Ollama)
    timeout: 60,                          // seconds
    headers: ['X-Team' => 'support'],     // added to every request
);

$response = $client->post('https://api.cerebras.ai/v1/chat/completions', [], ['model' => '...']);
$response->status;          // 200
$response->json();          // decoded body
$response->header('retry-after');
```

Every request is sent as JSON with `Content-Type: application/json` and `Accept: application/json`.
Header priority: request headers > client headers > defaults.

| Situation | Result |
|---|---|
| Any HTTP status (200, 404, 500...) | `HttpResponse` is returned, no exception |
| Server unreachable or timeout | `ConnectionException` |
| Body cannot be turned into JSON | `ApiException` |
| `apiKey` is an empty string, `timeout` < 1 | `ConfigurationException` |
| cURL extension missing | `ConfigurationException` |

## RetryingHttpClient

A **decorator**: it wraps any `HttpClientInterface` and is one itself, so the provider and the
embedder do not know it is there.

```php
use Juksgraphic\ChatBot\Http\RetryingHttpClient;

$client = new RetryingHttpClient(
    new CurlHttpClient(apiKey: $key),
    retries: 2,          // extra tries after the first (0 to 10)
    delay: 0.5,          // first wait in seconds, doubled each time: 0.5 s, 1 s, 2 s...
    maxDelay: 30.0,      // longest wait
    logger: $logger,     // optional PSR-3 logger: one warning per retry
);

$chatBot = new ChatBot($model, BaseUrl::Cerebras, $client);
$embedder = new OpenAiCompatibleEmbedder(BaseUrl::Gemini, new RetryingHttpClient(new CurlHttpClient(apiKey: $geminiKey)), 'gemini-embedding-001');
```

| Case | Retried? |
|---|---|
| No response (network error, timeout) | yes; after the last try the `ConnectionException` goes up |
| Status 408, 429, 500, 502, 503, 504 | yes; after the last try the response is returned, so the provider throws the right exception |
| Status 400, 401, 403, 404, 422... | no: trying again would fail the same way |
| `Retry-After: 3` | waits 3 s instead of the doubling wait |
| `Retry-After` longer than `maxDelay` | not waited: returned at once (`RateLimitException` with `retryAfter`) |

The worst wait with the defaults is 0.5 + 1 = 1.5 s. In a web page, keep `retries` small:
the user is waiting. Tests pass `sleep: fn () => null` to skip real waits.

## FakeHttpClient

Use it in your tests (and in your app's tests) to avoid real API calls and costs.

```php
use Juksgraphic\ChatBot\Http\FakeHttpClient;

$client = new FakeHttpClient([
    FakeHttpClient::response(['choices' => [['message' => ['content' => 'Hi!']]]]),
    FakeHttpClient::response(['error' => ['message' => 'Too many requests']], 429),
]);

// ... run code that uses $client ...

$client->requests();      // every request: ['url' => ..., 'headers' => ..., 'body' => ...]
$client->lastRequest();   // the last one, or null
```

Responses are returned in order. When the queue is empty, `ConnectionException` is thrown.

## HttpResponse

| Method | Returns |
|---|---|
| `isSuccess()` | `true` for 2xx |
| `header($name)` | header value (case insensitive) or `null` |
| `json()` | decoded body; throws `ApiException` if it is not a JSON object |
