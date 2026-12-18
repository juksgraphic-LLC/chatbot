# Conversation

Everything about **questions, answers and history**. No API call here: this folder only holds and
shapes data.

| File | Responsibility |
|---|---|
| `Role.php` | Enum: `system`, `user`, `assistant` |
| `Message.php` | One message in the API format (`role` + `content`) |
| `Answer.php` | One question + the bot answer + model, usage, date |
| `Conversation.php` | The history: an ordered list of `Answer` with an id |
| `MessageBuilder.php` | Builds the message list sent to the API |

## Single source of truth

The history stores **answers only**. API messages are **built from them** when needed:

```
Answer('Q1', 'A1')  ──►  user: Q1, assistant: A1
Answer('Q2', 'A2')  ──►  user: Q2, assistant: A2
```

So questions, answers and messages can never get out of sync.

**Refused answers are skipped** when building messages: the model never sees a
blocked question again, but it stays in `answers()`, `questions()` and the store.

## Answer

```php
$answer = $chatBot->ask('How long is the delivery?');

$answer->question;     // 'How long is the delivery?'
$answer->content;      // 'Delivery takes 3 to 5 days.'
$answer->truncated;    // true if cut by maxTokens
$answer->sources;      // list<Rag\Source>: document extracts used
$answer->refusalReason; // null, or 'too_long', 'forbidden_topic', 'no_source', 'off_topic', 'model'
$answer->isRefused();
$answer->toArray();
// [
//   'question'  => 'How long is the delivery?',
//   'answer'    => 'Delivery takes 3 to 5 days.',
//   'refused'   => false,
//   'refusalReason' => null,
//   'sources'   => [['file' => 'faq.md', 'chunk' => 0, 'excerpt' => '...', 'score' => 3.57]],
//   'model'     => 'gpt-oss-120b',
//   'usage'     => ['promptTokens' => 40, 'completionTokens' => 9, 'totalTokens' => 49],
//   'truncated' => false,
//   'createdAt' => '2026-12-18T10:00:00+00:00',
// ]

Answer::fromArray($array);   // rebuild it (from a database, localStorage...)
Answer::refusal('Q', 'Sorry.', 'forbidden_topic');   // refusal without API call: no model, 0 tokens
$answer->asRefused('model');                          // copy marked refused
```

## Conversation

```php
$history = $chatBot->history();

$history->id;              // random 32-char id; custom ids: 1-64 letters, digits, '-' or '_'
$history->answers();       // list<Answer>
$history->questions();     // ['Q1', 'Q2']
$history->last();          // latest Answer or null
$history->title();         // first question, max 80 chars (used in conversation lists)
$history->messages(2);     // API messages of the 2 latest answers
$history->count();
$history->isEmpty();
$history->clear();         // remove answers, keep the id
$history->toArray();       // ['id' => '...', 'answers' => [...]]

Conversation::fromArray($data);
```

## MessageBuilder

Builds what is sent to the API, always in this order:

1. the **system prompt** (skipped when empty);
2. the **latest past answers**, as user/assistant pairs (`historyLimit`, default `10`);
3. the **new question**.

```php
$builder = new MessageBuilder(historyLimit: 2);
$builder->build('Q3', $history, 'Be short.');
// [system: Be short.] [user: Q1] [assistant: A1] [user: Q2] [assistant: A2] [user: Q3]
```

`historyLimit` keeps the request small: the model only sees the latest exchanges.
`0` means no memory at all. The full history is still kept in `Conversation`.

## Errors

| Problem | Exception |
|---|---|
| Negative `historyLimit` or `limit` | `ConfigurationException` |
| Empty or unsafe conversation id | `ConfigurationException` |
| `fromArray()` with a missing `question` / `answer`, or a bad date | `ConfigurationException` |
