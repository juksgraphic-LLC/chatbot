# examples

Runnable examples with a **real API**. They are not part of the test suite
and are not shipped with the Composer package.

## Setup (once)

```bash
cp .env.example .env     # then put your keys in .env
```

`.env` is git-ignored. The scripts load it with `Tests\Support\EnvLoader` (a dev helper:
in your app, read keys from your own config).
Choose the model with `CEREBRAS_MODEL` (default `gpt-oss-120b`).

## Web: a JSON API and a demo page

```bash
php -S 127.0.0.1:8000 -t examples/web     # then open http://127.0.0.1:8000
```

| File | What it does |
|---|---|
| `web/bootstrap.php` | Builds the shop bot (documents, strict mode, retry, index cache); reads and checks the request |
| `web/api.php` | `POST {question, conversation?}` → `{answer, conversation}`; 422 for bad input, 503 for API errors |
| `web/stream.php` | Same input, answer as Server-Sent Events: `text` pieces, then `done` or `error` |
| `web/index.html` | Small demo page: keeps the guest conversation in `localStorage`, streaming switch |

The page is a demo, not a product: add authentication and rate limiting in a real app.

## Laravel (to copy into your app)

Not run here: copy the files and adapt names.

| File | Copy to | What it shows |
|---|---|---|
| `laravel/ChatController.php` | `app/Http/Controllers/` | Database history for logged-in users, `localStorage` for guests, streaming, list / show / delete chats |
| `laravel/routes.php` | `routes/api.php` | Routes with `throttle` (cost control) and `auth:sanctum` |
| `laravel/migration.php` | `database/migrations/` | Creates the chatbot tables with `PdoSchema` |

Keys come from `config('services.cerebras.key')`, documents from `resource_path('chatbot')`.

## One script per feature

| Script | What it shows |
|---|---|
| `step2-provider.php` | One raw call to Cerebras with `OpenAiCompatibleProvider` + `CurlHttpClient` |
| `step3-chatbot.php` | A 2-question chat: the bot remembers the first answer |
| `step4-persona.php` | A shop bot named Juks: system prompt, answers, off-topic refusal, `config()` |
| `step5-storage.php` | Logged-in user saved in SQLite across two requests, owners kept apart, guest with `export()` / `import()` |
| `step6-rag.php` | Answers from `docs/` (FAQ, products, shops) in strict mode, with sources |
| `step7-guards.php` | Forbidden topic, no document, too long question: refused with 0 tokens; `check()` |
| `step8-embeddings.php` | Keywords vs hybrid search; needs `EMBEDDINGS_*` (Cerebras has no embeddings) |
| `step9-production.php` | Retry client, PSR-3 logs, a token-counting hook, index cache |
| `step10-options.php` | Answers from a PDF, classifier refusal by meaning, streamed answer in the terminal |

```bash
php examples/step6-rag.php
```

Without `.env`: `CEREBRAS_API_KEY=your-key php examples/step3-chatbot.php`.

`docs/` holds the small shop documents used by the examples.
Caches are written to `examples/.cache/` (git-ignored, safe to delete).
Every script prints arrays as JSON, exactly what a front-end receives.
