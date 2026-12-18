# Exceptions

Every error thrown by the library extends **`ChatBotException`**.
One `catch` is enough to handle them all:

```php
use Juksgraphic\ChatBot\Exceptions\ChatBotException;

try {
    // any library call
} catch (ChatBotException $error) {
    echo $error->getMessage();
}
```

## Tree

```
RuntimeException (PHP)
└── ChatBotException
    ├── ConfigurationException      bad config value or bad input
    ├── ConnectionException         no HTTP response (network, timeout)
    ├── StorageException            history cannot be loaded or saved
    ├── DocumentLoadException       a knowledge file is missing, unsupported or broken
    ├── EmbeddingException          vectors of different sizes, or an empty vector
    └── ApiException                the API answered with an error
        ├── AuthenticationException     401 / 403: wrong or missing API key
        └── RateLimitException          429: too many requests (+ retryAfter)
```

| File | When it is thrown |
|---|---|
| `ChatBotException.php` | Base class, never thrown directly |
| `ConfigurationException.php` | Empty, out of range or invalid value; missing PHP extension; bad message format; bad `fromArray()` data |
| `ConnectionException.php` | Server unreachable, timeout, or empty `FakeHttpClient` queue |
| `ApiException.php` | Error status from the API, or a reply that cannot be read |
| `AuthenticationException.php` | Status 401 or 403 |
| `RateLimitException.php` | Status 429 |
| `StorageException.php` | SQL error, unknown or foreign conversation, missing store, bad PDO setup, vector file that cannot be written or is damaged |
| `DocumentLoadException.php` | Knowledge file or folder missing, no loader for the file type, unreadable file, invalid JSON |
| `EmbeddingException.php` | Two vectors of different sizes (embedding model changed), empty vector |

## Extra data on API errors

```php
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\RateLimitException;

try {
    $provider->chat($messages, $options);
} catch (RateLimitException $error) {
    sleep($error->retryAfter ?? 5);       // seconds, may be null
} catch (ApiException $error) {
    $error->statusCode;                   // 400, 500... (0 when unknown)
    $error->responseBody;                 // raw body, for logs
}
```

`ApiException::fromStatus($status, $body, $retryAfter)` picks the right class from the status.

## Named constructors

Messages stay the same everywhere because exceptions are built with small static methods:

```php
ConfigurationException::emptyValue('name');
ConfigurationException::outOfRange('temperature', 3, 0, 2);
ConfigurationException::invalidUrl('abc');
ConfigurationException::tooMany('stop', 4);
ConfigurationException::missingExtension('curl', 'CurlHttpClient');
ConfigurationException::invalidMessage(0);
ConfigurationException::invalidData('answer', 'a string "question" and a string "answer"');

ConnectionException::failed($url, $error);
ConnectionException::noFakeResponse();

ApiException::fromStatus(429, $body, 30);
ApiException::invalidResponse('missing "choices"', $status, $body);
ApiException::invalidRequestBody($reason);

StorageException::queryFailed('save conversation "x"', $pdoError);
StorageException::notFound($id);
StorageException::forbidden($id);
StorageException::noStore('conversations');
StorageException::unsupportedDriver('oci');
StorageException::invalidPrefix($prefix);
StorageException::wrongErrorMode('PdoVectorStore');
StorageException::fileFailed('write', $path);
StorageException::invalidFile($path, 'a JSON vector file');
StorageException::needsPostgres('PgVectorStore', 'mysql');

EmbeddingException::dimensionMismatch(1536, 768);
EmbeddingException::emptyVector();

DocumentLoadException::notFound($path);
DocumentLoadException::unsupported($path);
DocumentLoadException::noPdfReader($path);
DocumentLoadException::pdfFailed($path, 'no text found');
DocumentLoadException::unreadable($path);
DocumentLoadException::invalidJson($path, $reason);
```

