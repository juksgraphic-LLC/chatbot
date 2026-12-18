# tests/Support

Helpers for tests and `examples/`. **Not part of the library**: they are only autoloaded in
development (`autoload-dev`), so apps that install the package never get them.

| File | Responsibility |
|---|---|
| `EnvLoader.php` | Reads a `.env` file and sets the variables with `putenv()`, `$_ENV`, `$_SERVER` |
| `ArrayLogger.php` | PSR-3 logger for tests: keeps every log, `lines()` gives `level: message` |
| `SearchableMemoryStore.php` | `SearchableVectorStoreInterface` in memory: acts like pgvector, records calls |
| `FakeEmbedder.php` | `EmbedderInterface` for tests: one dimension per word family, counts its calls |

## EnvLoader

```php
use Juksgraphic\ChatBot\Tests\Support\EnvLoader;

EnvLoader::load(__DIR__.'/../.env');   // returns the variables it set
```

Rules:

- A missing file is ignored (no error).
- Blank lines, `# comments` and lines without `=` are skipped.
- `export NAME=value`, `NAME="value"` and `NAME='value'` are accepted.
- An empty value (`NAME=`) is treated as "not set".
- A variable already set in the shell is **never** overwritten.

It is called by `tests/Pest.php` (for live tests) and by every script in `examples/`.

## FakeEmbedder

A tiny embedder with no API. Each dimension is a word family (delivery, returns, price, shoes, payment),
so "colis" and "livraison" get close vectors, like with a real model. Words outside the families give a zero vector.

```php
$embedder = new FakeEmbedder;                 // name(): "fake-embed"
$embedder->embed(['Mon colis ?']);            // [[1.0, 0.0, 0.0, 0.0, 0.0]]
$embedder->calls;                             // texts of each embed() call
$embedder->textsSent();                       // total texts embedded, to check the cache
```

## Why the library itself does not read `.env`

A library should not decide where secrets come from. Your app (Laravel, Symfony, plain PHP...)
already has its own config system: it reads the key and passes it to `CurlHttpClient`.
