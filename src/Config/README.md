# Config

Value objects that describe **how the bot is set up**.
They hold data and check it. They do not call any API.

| File | Responsibility (one each, SRP) |
|---|---|
| `Persona.php` | Who the bot is: name, behavior, language |
| `Scope.php` | What the bot may answer: allowed / forbidden topics, refusal message, strict mode |
| `ModelOptions.php` | Which model to call and its generation settings |
| `BaseUrl.php` | Known API base URLs (Cerebras, OpenAI, Mistral, Gemini, Ollama) and URL cleaning |

## Rules shared by every class

- **Immutable** – classes are `final readonly`. A `with...()` method returns a **new copy**; the original never changes.
- **Validated** – invalid values throw `ConfigurationException` right in the constructor, so a bad object can never exist.
- **Array friendly** – `fromArray()` / `toArray()` let you store a config in a database, a JSON file or a `.env`.

## Persona

```php
use Juksgraphic\ChatBot\Config\Persona;

$persona = new Persona(
    name: 'Juks',
    behavior: 'You are a support agent. Answer in 3 sentences max.',
    language: 'fr',          // null = same language as the user
);

$persona = $persona->withBehavior('Be friendly and use emojis.');
$persona->toArray();        // ['name' => 'Juks', 'behavior' => '...', 'language' => 'fr']
```

## Scope

```php
use Juksgraphic\ChatBot\Config\Scope;

$scope = new Scope(
    allowedTopics: ['orders', 'delivery', 'products'],
    forbiddenTopics: ['politics', 'medical advice'],
    refusalMessage: 'Sorry, I only answer questions about our shop.',
    strict: true,            // answer only from the given documents (RAG)
);

$scope->hasLimits();         // true
```

Topics are trimmed, empty values and duplicates are removed.

## ModelOptions

```php
use Juksgraphic\ChatBot\Config\ModelOptions;

$options = new ModelOptions(
    model: 'llama-3.3-70b',
    temperature: 0.3,        // 0 to 2
    maxTokens: 1024,         // at least 1
    topP: null,              // 0 to 1, optional
    stop: [],                // at most 4 words
    seed: null,              // optional
);

$options->toRequest();
// ['model' => 'llama-3.3-70b', 'temperature' => 0.3, 'max_completion_tokens' => 1024]
```

`toRequest()` gives the fields in the **Cerebras / OpenAI request format**. Empty optional values are left out.
`toArray()` gives the same values with the library's own key names.

## BaseUrl

```php
use Juksgraphic\ChatBot\Config\BaseUrl;

BaseUrl::resolve(BaseUrl::Cerebras);              // 'https://api.cerebras.ai/v1'
BaseUrl::resolve('http://localhost:11434/v1/');   // 'http://localhost:11434/v1'
BaseUrl::resolve('not a url');                    // throws ConfigurationException
```

`BaseUrl::Mistral` (`https://api.mistral.ai/v1`), `BaseUrl::Gemini`
(`https://generativelanguage.googleapis.com/v1beta/openai`) and `BaseUrl::Ollama` (`http://localhost:11434/v1`)
are useful for embeddings: Cerebras has no embeddings API.

Any OpenAI-compatible server works with a custom string URL.

## Errors

| Problem | Message |
|---|---|
| Empty name / model / refusal message / URL | `The value of "x" cannot be empty.` |
| Temperature, maxTokens or topP out of range | `The value of "x" must be between a and b, v given.` |
| More than 4 stop words | `The field "stop" accepts at most 4 items.` |
| Bad URL | `The base URL "x" is not a valid http(s) URL.` |
