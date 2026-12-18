# Providers

Implementations of `Contracts\ProviderInterface` and the objects they return.

| File | Responsibility |
|---|---|
| `OpenAiCompatibleProvider.php` | Talks to any `/chat/completions` API (Cerebras, OpenAI, Groq, Ollama...) |
| `ChatResponse.php` | The model reply: text, model, finish reason, usage, raw data |
| `Usage.php` | Tokens used by one call |
| `SseParser.php` | Cuts a Server-Sent Events stream into events (pieces may split an event) |
| `StreamedReply.php` | Builds a `ChatResponse` from stream chunks; skips reasoning text |

## OpenAiCompatibleProvider

```php
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Providers\OpenAiCompatibleProvider;

$provider = new OpenAiCompatibleProvider(
    BaseUrl::Cerebras,                         // or 'https://api.openai.com/v1', 'http://localhost:11434/v1'...
    new CurlHttpClient(apiKey: getenv('CEREBRAS_API_KEY')),
);

$reply = $provider->chat(
    [
        ['role' => 'system', 'content' => 'Your name is Juks.'],
        ['role' => 'user', 'content' => 'Hello!'],
    ],
    new ModelOptions('gpt-oss-120b'),
);

$reply->content;      // 'Hello! I am Juks...'
$reply->toArray();    // ['content' => ..., 'model' => ..., 'finishReason' => 'stop', 'usage' => [...]]
```

### What it sends

```
POST {baseUrl}/chat/completions
{ "model": "...", "temperature": 0.3, "max_completion_tokens": 1024, "messages": [ ... ] }
```

The body is `ModelOptions::toRequest()` plus the messages.
The API key is **not** handled here: the HTTP client adds it.

### What it does with the reply

| API reply | Result |
|---|---|
| 2xx with `choices[0].message` | `ChatResponse` |
| 401 / 403 | `AuthenticationException` |
| 429 | `RateLimitException` with `retryAfter` (seconds, from the `Retry-After` header) |
| Any other 4xx / 5xx | `ApiException` with `statusCode` and `responseBody` |
| 2xx but not JSON or no `choices` | `ApiException` ("The API response is invalid...") |

The error text is read from `error.message` (OpenAI format) or `message` (Cerebras format).

### Message checks (before any API call)

- The list must not be empty.
- Each message needs a `role` (`system`, `user` or `assistant`) and a string `content`.

Otherwise a `ConfigurationException` is thrown and no request is sent.

## Streaming

`OpenAiCompatibleProvider` implements `StreamingProviderInterface`:

```php
$reply = $provider->stream($messages, $options, function (string $text) {
    echo $text;                      // each new piece, as soon as it arrives
});
$reply->content;                     // the full text, like chat()
$reply->usage;                       // from the last chunk
```

It sends `"stream": true` and `"stream_options": {"include_usage": true}`, then reads
`delta.content` of each `chat.completion.chunk`. Reasoning models also stream `delta.reasoning`:
it is **skipped**. The client must implement `StreamingHttpClientInterface` (`CurlHttpClient`,
`FakeHttpClient`, `RetryingHttpClient` do). An error status throws before any text is given.

## ChatResponse

| Member | Meaning |
|---|---|
| `content` | Text written by the model (empty string if the API sent `null`) |
| `model` | Model that answered |
| `finishReason` | `stop`, `length`... |
| `isTruncated()` | `true` when the answer was cut by `maxTokens` |
| `usage` | `Usage` object |
| `raw` | Full decoded API body, for debugging (not in `toArray()`) |

### Reasoning models (gpt-oss, qwen-3...)

Some models "think" before answering, and thinking uses `completion` tokens. With a small
`maxTokens`, all tokens can go into thinking: `content` is then **empty** and `finishReason` is
`length` (`isTruncated()` returns `true`). Keep `maxTokens` at a few hundred or more with these models.

## Usage

`promptTokens`, `completionTokens`, `totalTokens`. Missing values are `0`. The total is computed if the API omits it.
