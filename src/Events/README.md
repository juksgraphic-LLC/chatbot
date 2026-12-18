# Events

Hooks on `ChatBot::ask()`: run your code at each step, without changing the library.
Used for logs, statistics, cost tracking, alerts...

```php
use Juksgraphic\ChatBot\Events\ChatEvent;
use Juksgraphic\ChatBot\Events\Event;

$chatBot->on(Event::Answered, function (ChatEvent $event) use ($db) {
    $db->insert('chat_usage', ['tokens' => $event->answer->usage->totalTokens, 'ms' => $event->durationMs]);
});

$chatBot->logger($logger);                    // every event to a PSR-3 logger
```

## Classes

| File | Responsibility |
|---|---|
| `Event.php` | The 5 moments you can listen to (enum) |
| `ChatEvent.php` | What a listener receives (read-only) |
| `EventDispatcher.php` | Keeps listeners and calls them in order |
| `LogListener.php` | A ready listener: writes events to a PSR-3 logger |

## Events and their fields

Every `ChatEvent` has `event`, `question` (trimmed), `conversationId` and `durationMs` (since the question arrived).

| Event | When | Extra fields |
|---|---|---|
| `Event::Asking` | question received, before guards and search | – |
| `Event::Searched` | documents searched (only with a knowledge base) | `sources` |
| `Event::Refused` | the bot refused (guard or model) | `answer`, `guard` (`null` when the model refused) |
| `Event::Answered` | answer added to the history and saved, **refused ones too** | `answer`, `sources` |
| `Event::Failed` | a library error stopped the question; the error is thrown after | `error` |

Order: `Asking` → (`Searched`) → (`Refused`) → `Answered`, or `Asking` → ... → `Failed`.
An empty question throws before any event.

## Rules

- Listeners run in the order they were added, **synchronously**: keep them fast.
- A listener error is **not caught**: it goes up to your code.
- Listeners only read: they cannot change the question or the answer.
- `$chatBot->events()` gives the `EventDispatcher` (`onAll()`, `count()`, `clear()`).

## LogListener (PSR-3)

`$chatBot->logger($logger, logContent: false)` adds a `LogListener` to every event:

| Event | Level | Context |
|---|---|---|
| `Asking` | debug | `conversation`, `duration_ms`, `question_length` |
| `Searched` | debug | + `sources`, `files`, `best_score` |
| `Refused` | notice | + `reason`, `detail` |
| `Answered` | info (warning when truncated) | + `model`, `prompt_tokens`, `completion_tokens`, `total_tokens`, `sources` |
| `Failed` | error | + `error` (class), `message`, `status` |

**Question and answer texts are not logged by default**: they may hold personal data (GDPR).
Pass `logContent: true` to add `question` and `answer` (for debugging only).
API keys are never logged. Messages start with `ChatBot: ` so you can filter them.

Works with Monolog, Laravel (`Log::channel(...)`), Symfony, or any `Psr\Log\LoggerInterface`.

## Dependencies

`Events` uses `Conversation\Answer`, `Guard\GuardResult`, `Rag\Source`, `Exceptions\ApiException`
and `psr/log`. Only `ChatBot` emits events.
