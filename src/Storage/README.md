# Storage

Where conversations are **saved between HTTP requests**. Each class implements
`Contracts\ConversationStoreInterface`.

| File | Responsibility |
|---|---|
| `InMemoryStore.php` | Keeps conversations in PHP memory (lost at the end of the request). For tests and scripts. |
| `PdoStore.php` | Saves conversations in SQL with PDO: **SQLite, MySQL / MariaDB, PostgreSQL**. One store = one owner. |
| `PdoSchema.php` | Creates the two tables `PdoStore` needs, with the right SQL for each driver. |

## Which one to use

| Situation | Solution |
|---|---|
| Logged-in user | `PdoStore` with the user id as `ownerId` |
| Guest, keep the chat in the browser | No store: `export()` → `localStorage`, then `import()` (see below) |
| Guest, keep the chat on the server | `PdoStore` with `ownerId: null` (shared guest space, protected by random ids) |
| Tests | `InMemoryStore` |

## Logged-in user (database)

```php
use Juksgraphic\ChatBot\Storage\PdoStore;

$pdo = new PDO('mysql:host=127.0.0.1;dbname=shop;charset=utf8mb4', 'user', 'secret', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,   // required (default since PHP 8)
]);

$store = new PdoStore($pdo, ownerId: $user->id);
$store->createTables();   // once, at install (safe to run again)

// Request 1: new chat
$chatBot->store($store)->ask('I want running shoes, size 43.');
$id = $chatBot->conversationId();          // send it to the front-end

// Request 2: continue the chat
$chatBot->store($store)->conversation($id)->ask('Which size did I give you?');

$chatBot->conversations();   // sidebar: [['id' => ..., 'title' => ..., 'answers' => 2, 'updatedAt' => ...], ...]
$chatBot->deleteConversation();
```

The conversation is **saved after every answer**. If the API fails, nothing is saved.

### Tables

`PdoSchema` creates (default prefix `chatbot_`, change it with `new PdoStore($pdo, $owner, prefix: 'shop_')`):

| Table | Columns |
|---|---|
| `chatbot_conversations` | `id`, `owner_id`, `title` (first question), `answers_count`, `created_at`, `updated_at` |
| `chatbot_answers` | `conversation_id`, `position`, `question`, `answer`, `sources` (JSON, nullable), `model`, `prompt_tokens`, `completion_tokens`, `total_tokens`, `truncated`, `refusal_reason` (nullable), `created_at` |

- Dates are text in **UTC** (`2026-12-18T20:38:09.617842+00:00`), so they sort correctly on every driver.
- Tokens are stored per answer, so you can measure costs per user with plain SQL.
- `sources` holds the document extracts of the answer as JSON (`NULL` when there are none).
- `refusal_reason` is `NULL` for normal answers, else the guard reason (`forbidden_topic`...).
- MySQL uses `MEDIUMTEXT` and `utf8mb4` (emojis work). See the SQL with `(new PdoSchema($pdo))->statements('mysql')`.

### Security

- A store **only sees its owner's rows**: `load()`, `all()` and `delete()` filter on `owner_id`.
- `save()` refuses to overwrite a conversation that belongs to another owner (`StorageException`).
- Conversation ids are checked (`1-64` letters, digits, `-`, `_`) before reaching SQL, and every query
  uses prepared statements. The table prefix only accepts letters, digits and `_`.

## Guest user (localStorage)

The library runs on the server, so it **cannot write to the browser**. It gives you an array instead:

```php
// Server: send the conversation to the browser
return json_encode($chatBot->export());   // ['id' => '...', 'answers' => [...]]

// Browser (JavaScript): localStorage.setItem('chat', JSON.stringify(data))
// Next request: the browser sends it back

// Server: restore it
$chatBot->import(json_decode($request->body, true))->ask('Next question');
```

`import()` validates the data (it comes from the browser, so it is not trusted).
If the guest logs in, set a store after `import()`: the chat is saved in their account at the next question.

## Write your own store (strategy)

Implement 4 methods: `load(id)`, `save(conversation)`, `delete(id)`, `all()`. Example ideas: Redis,
PHP sessions, Laravel Eloquent. Use `Conversation::toArray()` / `fromArray()` to serialize.

## Errors

All errors are `StorageException`:

| Case | Message |
|---|---|
| SQL error | `Could not save conversation "x": ...` (original `PDOException` in `getPrevious()`) |
| `conversation('x')` with an unknown id | `The conversation "x" does not exist.` |
| Saving another owner's id | `The conversation "x" belongs to another owner.` |
| `conversation()`, `conversations()`, `deleteConversation()` without `store()` | `...() needs a store: call store() first.` |
| PDO not in exception mode | `PdoStore needs PDO::ATTR_ERRMODE set to PDO::ERRMODE_EXCEPTION.` |
| Unknown driver / bad prefix | `... is not supported` / `... may only contain letters, digits and underscores.` |
