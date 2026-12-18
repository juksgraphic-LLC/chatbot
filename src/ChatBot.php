<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot;

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Config\Persona;
use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Contracts\ConversationStoreInterface;
use Juksgraphic\ChatBot\Contracts\DocumentLoaderInterface;
use Juksgraphic\ChatBot\Contracts\EmbedderInterface;
use Juksgraphic\ChatBot\Contracts\GuardInterface;
use Juksgraphic\ChatBot\Contracts\HttpClientInterface;
use Juksgraphic\ChatBot\Contracts\IndexCacheInterface;
use Juksgraphic\ChatBot\Contracts\PromptBuilderInterface;
use Juksgraphic\ChatBot\Contracts\ProviderInterface;
use Juksgraphic\ChatBot\Contracts\RetrieverInterface;
use Juksgraphic\ChatBot\Contracts\StreamingProviderInterface;
use Juksgraphic\ChatBot\Contracts\VectorStoreInterface;
use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Conversation\Conversation;
use Juksgraphic\ChatBot\Conversation\MessageBuilder;
use Juksgraphic\ChatBot\Embeddings\EmbeddingRetriever;
use Juksgraphic\ChatBot\Embeddings\InMemoryVectorStore;
use Juksgraphic\ChatBot\Events\ChatEvent;
use Juksgraphic\ChatBot\Events\Event;
use Juksgraphic\ChatBot\Events\EventDispatcher;
use Juksgraphic\ChatBot\Events\LogListener;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use Juksgraphic\ChatBot\Guard\ClassifierGuard;
use Juksgraphic\ChatBot\Guard\GuardChain;
use Juksgraphic\ChatBot\Guard\GuardResult;
use Juksgraphic\ChatBot\Prompt\SystemPromptBuilder;
use Juksgraphic\ChatBot\Providers\OpenAiCompatibleProvider;
use Juksgraphic\ChatBot\Rag\HybridRetriever;
use Juksgraphic\ChatBot\Rag\KeywordRetriever;
use Juksgraphic\ChatBot\Rag\KnowledgeBase;
use Juksgraphic\ChatBot\Rag\Source;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Main entry point: ask questions, read answers.
 *
 * A facade: it wires the parts together,
 * each part does the real work.
 */
final class ChatBot
{
    /** Bot name used until name() is called. */
    public const string DEFAULT_NAME = 'Assistant';

    /** Keys accepted by configure(). */
    public const array CONFIG_KEYS = ['persona', 'scope', 'options', 'historyLimit'];

    /** Who the bot is. */
    private Persona $persona;

    /** What the bot may answer. */
    private Scope $scope;

    /** Writes the system prompt. */
    private PromptBuilderInterface $promptBuilder;

    /** Model and generation settings. */
    private ModelOptions $options;

    /** API the questions are sent to. */
    private ProviderInterface $provider;

    /** Builds the message list for the API. */
    private MessageBuilder $builder;

    /** Questions and answers of this chat. */
    private Conversation $conversation;

    /** Where conversations are saved, null for none. */
    private ?ConversationStoreInterface $store = null;

    /** Documents the bot answers from, null for none. */
    private ?KnowledgeBase $knowledge = null;

    /** Document extracts sent per question. */
    private int $topK = 4;

    /** Checks run before calling the API. */
    private GuardChain $guards;

    /** Listeners of ask() events. */
    private EventDispatcher $events;

    /**
     * Create a chatbot.
     *
     * @param  string|ModelOptions  $model  Model id or full options.
     * @param  string|BaseUrl  $baseUrl  Known provider or custom URL.
     * @param  HttpClientInterface  $client  Client that sends requests.
     * @param  array<int, string>  $files  Knowledge files or folders (RAG).
     *
     * @throws ConfigurationException When a value is invalid.
     * @throws DocumentLoadException When a file is missing or unsupported.
     */
    public function __construct(
        string|ModelOptions $model,
        string|BaseUrl $baseUrl,
        HttpClientInterface $client,
        array $files = [],
    ) {
        $this->persona = new Persona(self::DEFAULT_NAME);
        $this->scope = new Scope;
        $this->promptBuilder = new SystemPromptBuilder;
        $this->guards = GuardChain::defaults();
        $this->events = new EventDispatcher;
        $this->options = is_string($model) ? new ModelOptions($model) : $model;
        $this->provider = new OpenAiCompatibleProvider($baseUrl, $client);
        $this->builder = new MessageBuilder;
        $this->conversation = new Conversation;

        if ($files !== []) {
            $this->knowledge = new KnowledgeBase;

            foreach ($files as $path) {
                $this->knowledge->add($path);
            }
        }
    }

    /**
     * Ask a question and get the answer.
     *
     * Guards run first without sources, then again
     * after the search: a refused question gets the
     * refusal message without any API call.
     * The answer is added to the history,
     * then saved when a store is set.
     * Listeners get Asking, Searched, Refused,
     * Answered or Failed events.
     *
     * @param  string  $question  Question from the user.
     * @return Answer
     *
     * @throws ConfigurationException When the question is empty.
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     * @throws StorageException When saving fails.
     * @throws DocumentLoadException When a knowledge file cannot be read.
     */
    public function ask(string $question): Answer
    {
        return $this->run($question, null);
    }

    /**
     * Ask a question and stream the answer.
     *
     * $onText gets each piece of text as it
     * arrives (a refusal comes as one piece).
     * The full Answer is returned and saved
     * like with ask().
     *
     * @param  string  $question  Question from the user.
     * @param  callable(string): void  $onText  Gets each piece of text.
     * @return Answer
     *
     * @throws ConfigurationException When the question is empty or the provider cannot stream.
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     * @throws StorageException When saving fails.
     * @throws DocumentLoadException When a knowledge file cannot be read.
     */
    public function askStream(string $question, callable $onText): Answer
    {
        if (! $this->provider instanceof StreamingProviderInterface) {
            throw ConfigurationException::invalidData('provider', 'a StreamingProviderInterface to stream');
        }

        return $this->run($question, $onText);
    }

    /**
     * Run one question, streamed or not.
     *
     * @param  string  $question  Question from the user.
     * @param  (callable(string): void)|null  $onText  Gets text pieces, null to wait.
     * @return Answer
     *
     * @throws ConfigurationException When the question is empty.
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     * @throws StorageException When saving fails.
     * @throws DocumentLoadException When a knowledge file cannot be read.
     */
    private function run(string $question, ?callable $onText): Answer
    {
        $question = trim($question);

        if ($question === '') {
            throw ConfigurationException::emptyValue('question');
        }

        $start = hrtime(true);
        $this->emit(Event::Asking, $question, $start);

        try {
            // Cheap guards first: a refusal skips the search
            $check = $this->guards->check($question, $this->scope, null);
            $sources = null;

            if (! $check->isRefused() && $this->knowledge !== null) {
                $sources = $this->knowledge->search($question, $this->topK);
                $this->emit(Event::Searched, $question, $start, sources: $sources);
                $check = $this->guards->check($question, $this->scope, $sources);
            }

            if ($check->isRefused()) {
                $answer = Answer::refusal($question, $this->scope->refusalMessage, (string) $check->reason);

                if ($onText !== null) {
                    $onText($answer->content);
                }
            } else {
                $answer = $this->callModel($question, $sources, $onText);
            }

            $this->conversation->add($answer);
            $this->store?->save($this->conversation);
        } catch (ChatBotException $error) {
            $this->emit(Event::Failed, $question, $start, error: $error);

            throw $error;
        }

        if ($answer->isRefused()) {
            $this->emit(Event::Refused, $question, $start, $sources, $answer, $check->isRefused() ? $check : null);
        }

        $this->emit(Event::Answered, $question, $start, $sources, $answer);

        return $answer;
    }

    /**
     * Get every answer as arrays.
     *
     * @return list<array<string, mixed>> Answer::toArray() items, oldest first.
     */
    public function answers(): array
    {
        return array_map(fn (Answer $answer) => $answer->toArray(), $this->conversation->answers());
    }

    /**
     * Get every question asked so far.
     *
     * @return list<string> Oldest first.
     */
    public function questions(): array
    {
        return $this->conversation->questions();
    }

    /**
     * Get the latest answer.
     *
     * @return Answer|null Null before the first question.
     */
    public function lastAnswer(): ?Answer
    {
        return $this->conversation->last();
    }

    /**
     * Get the full conversation object.
     *
     * @return Conversation
     */
    public function history(): Conversation
    {
        return $this->conversation;
    }

    /**
     * Start a new empty conversation.
     *
     * @return self
     */
    public function reset(): self
    {
        $this->conversation = new Conversation;

        return $this;
    }

    /**
     * Replace all guards (strategy).
     *
     * Call with no guard to disable them all.
     *
     * @param  GuardInterface  ...$guards  Guards, run in order.
     * @return self
     */
    public function useGuards(GuardInterface ...$guards): self
    {
        $this->guards = new GuardChain($guards);

        return $this;
    }

    /**
     * Add a guard after the current ones.
     *
     * @param  GuardInterface  $guard  Extra guard.
     * @return self
     */
    public function addGuard(GuardInterface $guard): self
    {
        $this->guards = $this->guards->with($guard);

        return $this;
    }

    /**
     * Get the active guards.
     *
     * @return list<GuardInterface>
     */
    public function guards(): array
    {
        return $this->guards->guards;
    }

    /**
     * Add a guard that asks a model (classifier).
     *
     * Refuses off-topic questions by meaning.
     * Uses the current provider; one small call
     * per question, only when topics are set.
     *
     * @param  string|ModelOptions|null  $model  Classifier model, null for the chat model.
     * @param  bool  $failOpen  Allow when the reply is unclear.
     * @return self
     */
    public function useClassifier(string|ModelOptions|null $model = null, bool $failOpen = true): self
    {
        return $this->addGuard(new ClassifierGuard($this->provider, $model ?? $this->options->model, $failOpen));
    }

    /**
     * Check a question without the chat API.
     *
     * A ClassifierGuard still calls its model.
     *
     * @param  string  $question  Question to test.
     * @return GuardResult
     *
     * @throws DocumentLoadException When a knowledge file cannot be read.
     * @throws ApiException When a classifier or embeddings call fails.
     */
    public function check(string $question): GuardResult
    {
        $sources = $this->knowledge?->search($question, $this->topK);

        return $this->guards->check(trim($question), $this->scope, $sources);
    }

    /**
     * Save conversations in a store (strategy).
     *
     * @param  ConversationStoreInterface  $store  Memory, database...
     * @return self
     */
    public function store(ConversationStoreInterface $store): self
    {
        $this->store = $store;

        return $this;
    }

    /**
     * Continue a saved conversation.
     *
     * @param  string  $id  Conversation id.
     * @return self
     *
     * @throws StorageException When no store is set or not found.
     */
    public function conversation(string $id): self
    {
        $conversation = $this->requireStore('conversation')->load($id);

        if ($conversation === null) {
            throw StorageException::notFound($id);
        }

        $this->conversation = $conversation;

        return $this;
    }

    /**
     * Get the current conversation id.
     *
     * @return string
     */
    public function conversationId(): string
    {
        return $this->conversation->id;
    }

    /**
     * List saved conversations, newest first.
     *
     * @return list<array{id: string, title: string, answers: int, updatedAt: string}>
     *
     * @throws StorageException When no store is set or listing fails.
     */
    public function conversations(): array
    {
        return $this->requireStore('conversations')->all();
    }

    /**
     * Delete the current conversation and start a new one.
     *
     * @return self
     *
     * @throws StorageException When no store is set or deleting fails.
     */
    public function deleteConversation(): self
    {
        $this->requireStore('deleteConversation')->delete($this->conversation->id);

        return $this->reset();
    }

    /**
     * Export the conversation (for localStorage, sessions...).
     *
     * @return array{id: string, answers: list<array<string, mixed>>}
     */
    public function export(): array
    {
        return $this->conversation->toArray();
    }

    /**
     * Restore a conversation from export() data.
     *
     * Not saved until the next question.
     *
     * @param  array<string, mixed>  $data  Data from export().
     * @return self
     *
     * @throws ConfigurationException When data is invalid.
     */
    public function import(array $data): self
    {
        $this->conversation = Conversation::fromArray($data);

        return $this;
    }

    /**
     * Change the model temperature.
     *
     * @param  float  $temperature  From 0 to 2.
     * @return self
     *
     * @throws ConfigurationException When out of range.
     */
    public function temperature(float $temperature): self
    {
        $this->options = $this->options->withTemperature($temperature);

        return $this;
    }

    /**
     * Change the longest answer length.
     *
     * @param  int  $maxTokens  At least 1.
     * @return self
     *
     * @throws ConfigurationException When below 1.
     */
    public function maxTokens(int $maxTokens): self
    {
        $this->options = $this->options->withMaxTokens($maxTokens);

        return $this;
    }

    /**
     * Set how many past answers the model sees.
     *
     * @param  int  $limit  0 means no memory.
     * @return self
     *
     * @throws ConfigurationException When negative.
     */
    public function historyLimit(int $limit): self
    {
        $this->builder = new MessageBuilder($limit);

        return $this;
    }

    /**
     * Replace all model options.
     *
     * @param  ModelOptions  $options  New options.
     * @return self
     */
    public function useOptions(ModelOptions $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Replace the API provider (strategy).
     *
     * @param  ProviderInterface  $provider  Any provider implementation.
     * @return self
     */
    public function useProvider(ProviderInterface $provider): self
    {
        $this->provider = $provider;

        return $this;
    }

    /**
     * Get the current model options.
     *
     * @return ModelOptions
     */
    public function options(): ModelOptions
    {
        return $this->options;
    }

    /**
     * Set the bot name.
     *
     * @param  string  $name  Name the bot uses.
     * @return self
     *
     * @throws ConfigurationException When the name is empty.
     */
    public function name(string $name): self
    {
        $this->persona = $this->persona->withName($name);

        return $this;
    }

    /**
     * Set how the bot behaves.
     *
     * @param  string  $instructions  Tone, style, rules.
     * @return self
     */
    public function behavior(string $instructions): self
    {
        $this->persona = $this->persona->withBehavior($instructions);

        return $this;
    }

    /**
     * Force the answer language.
     *
     * @param  string|null  $language  Like "fr", null follows the user.
     * @return self
     */
    public function language(?string $language): self
    {
        $this->persona = $this->persona->withLanguage($language);

        return $this;
    }

    /**
     * Replace the whole persona.
     *
     * @param  Persona  $persona  New persona.
     * @return self
     */
    public function persona(Persona $persona): self
    {
        $this->persona = $persona;

        return $this;
    }

    /**
     * Set the only topics the bot answers.
     *
     * @param  array<int, string>  $topics  Allowed topics, empty for all.
     * @return self
     */
    public function allowedTopics(array $topics): self
    {
        $this->scope = $this->scope->withAllowedTopics($topics);

        return $this;
    }

    /**
     * Set topics the bot must refuse.
     *
     * @param  array<int, string>  $topics  Forbidden topics.
     * @return self
     */
    public function forbiddenTopics(array $topics): self
    {
        $this->scope = $this->scope->withForbiddenTopics($topics);

        return $this;
    }

    /**
     * Set the text used to refuse.
     *
     * @param  string  $message  Refusal text.
     * @return self
     *
     * @throws ConfigurationException When the message is empty.
     */
    public function refusalMessage(string $message): self
    {
        $this->scope = $this->scope->withRefusalMessage($message);

        return $this;
    }

    /**
     * Answer only from documents (used from step 6).
     *
     * @param  bool  $strict  True to enable.
     * @return self
     */
    public function strict(bool $strict = true): self
    {
        $this->scope = $this->scope->withStrict($strict);

        return $this;
    }

    /**
     * Replace the whole scope.
     *
     * @param  Scope  $scope  New scope.
     * @return self
     */
    public function scope(Scope $scope): self
    {
        $this->scope = $scope;

        return $this;
    }

    /**
     * Replace the prompt writer (strategy).
     *
     * @param  PromptBuilderInterface  $promptBuilder  Any prompt builder.
     * @return self
     */
    public function usePromptBuilder(PromptBuilderInterface $promptBuilder): self
    {
        $this->promptBuilder = $promptBuilder;

        return $this;
    }

    /**
     * Apply settings from an array (database, JSON...).
     *
     * Given values are merged into current ones.
     *
     * @param  array{persona?: array<string, mixed>, scope?: array<string, mixed>, options?: array<string, mixed>, historyLimit?: int}  $config  Settings, same shape as config().
     * @return self
     *
     * @throws ConfigurationException When a key or value is invalid.
     */
    public function configure(array $config): self
    {
        $unknown = array_diff(array_keys($config), self::CONFIG_KEYS);

        if ($unknown !== []) {
            throw ConfigurationException::invalidData(
                implode(', ', $unknown),
                'one of '.implode(', ', self::CONFIG_KEYS),
            );
        }

        if (isset($config['persona'])) {
            $this->persona = Persona::fromArray([...$this->persona->toArray(), ...$config['persona']]);
        }

        if (isset($config['scope'])) {
            $this->scope = Scope::fromArray([...$this->scope->toArray(), ...$config['scope']]);
        }

        if (isset($config['options'])) {
            $this->options = ModelOptions::fromArray([...$this->options->toArray(), ...$config['options']]);
        }

        if (isset($config['historyLimit'])) {
            $this->historyLimit((int) $config['historyLimit']);
        }

        return $this;
    }

    /**
     * Export all settings as an array.
     *
     * @return array{persona: array<string, mixed>, scope: array<string, mixed>, options: array<string, mixed>, historyLimit: int}
     */
    public function config(): array
    {
        return [
            'persona' => $this->persona->toArray(),
            'scope' => $this->scope->toArray(),
            'options' => $this->options->toArray(),
            'historyLimit' => $this->builder->historyLimit,
        ];
    }

    /**
     * Get the system prompt sent to the model.
     *
     * With a question, includes the found extracts.
     *
     * @param  string|null  $question  Question to search for, optional.
     * @return string
     *
     * @throws DocumentLoadException When a knowledge file cannot be read.
     */
    public function systemPrompt(?string $question = null): string
    {
        $sources = $question === null ? null : $this->knowledge?->search($question, $this->topK);

        return $this->promptBuilder->build($this->persona, $this->scope, $sources);
    }

    /**
     * Add a knowledge file or folder.
     *
     * @param  string  $path  File or folder path.
     * @return self
     *
     * @throws DocumentLoadException When missing or unsupported.
     */
    public function addFile(string $path): self
    {
        $this->knowledge ??= new KnowledgeBase;
        $this->knowledge->add($path);

        return $this;
    }

    /**
     * Add knowledge as plain text.
     *
     * @param  string  $text  Knowledge text.
     * @param  string  $label  Name shown in sources.
     * @return self
     */
    public function addText(string $text, string $label = 'text'): self
    {
        $this->knowledge ??= new KnowledgeBase;
        $this->knowledge->addText($text, $label);

        return $this;
    }

    /**
     * Replace the knowledge base (custom loaders, retriever...).
     *
     * @param  KnowledgeBase|null  $knowledge  New base, null to remove.
     * @return self
     */
    public function knowledge(?KnowledgeBase $knowledge): self
    {
        $this->knowledge = $knowledge;

        return $this;
    }

    /**
     * Read one more file type (strategy).
     *
     * Call it before adding files of that type,
     * like PdfLoader before addFile('guide.pdf').
     *
     * @param  DocumentLoaderInterface  $loader  File reader.
     * @return self
     */
    public function addLoader(DocumentLoaderInterface $loader): self
    {
        $this->knowledge ??= new KnowledgeBase;
        $this->knowledge->addLoader($loader);

        return $this;
    }

    /**
     * Choose how documents are searched (strategy).
     *
     * KeywordRetriever (default), EmbeddingRetriever or HybridRetriever.
     *
     * @param  RetrieverInterface  $retriever  Search strategy.
     * @return self
     */
    public function useRetriever(RetrieverInterface $retriever): self
    {
        $this->knowledge ??= new KnowledgeBase;
        $this->knowledge->useRetriever($retriever);

        return $this;
    }

    /**
     * Search documents by meaning, with embeddings.
     *
     * Shortcut for useRetriever(). Hybrid keeps the
     * keyword search too, so exact names still match.
     *
     * @param  EmbedderInterface  $embedder  Turns texts into vectors.
     * @param  VectorStoreInterface|null  $store  Vector cache, memory by default.
     * @param  bool  $hybrid  Mix with keywords (recommended).
     * @return self
     */
    public function embeddings(EmbedderInterface $embedder, ?VectorStoreInterface $store = null, bool $hybrid = true): self
    {
        $semantic = new EmbeddingRetriever($embedder, $store ?? new InMemoryVectorStore);

        return $this->useRetriever($hybrid ? new HybridRetriever([new KeywordRetriever, $semantic]) : $semantic);
    }

    /**
     * Set how many extracts are sent per question.
     *
     * @param  int  $count  From 1 to 20.
     * @return self
     *
     * @throws ConfigurationException When out of range.
     */
    public function topK(int $count): self
    {
        if ($count < 1 || $count > 20) {
            throw ConfigurationException::outOfRange('topK', $count, 1, 20);
        }

        $this->topK = $count;

        return $this;
    }

    /**
     * Find extracts for a question, without the chat API.
     *
     * With embeddings, the embeddings API is called.
     *
     * @param  string  $question  Question to search for.
     * @return list<Source> Empty without knowledge base.
     *
     * @throws DocumentLoadException When a knowledge file cannot be read.
     * @throws ApiException When the embeddings API fails.
     */
    public function search(string $question): array
    {
        return $this->knowledge?->search($question, $this->topK) ?? [];
    }

    /**
     * Get the knowledge base.
     *
     * @return KnowledgeBase|null Null without documents.
     */
    public function knowledgeBase(): ?KnowledgeBase
    {
        return $this->knowledge;
    }

    /**
     * Get the knowledge file paths.
     *
     * @return array<string, string> Label => path.
     */
    public function files(): array
    {
        return $this->knowledge?->files() ?? [];
    }

    /**
     * Listen to an ask() event (hook).
     *
     * @param  Event  $event  Moment to listen to.
     * @param  callable(ChatEvent): void  $listener  Called with a ChatEvent.
     * @return self
     */
    public function on(Event $event, callable $listener): self
    {
        $this->events->on($event, $listener);

        return $this;
    }

    /**
     * Write every event to a PSR-3 logger.
     *
     * @param  LoggerInterface  $logger  Monolog, Laravel Log...
     * @param  bool  $logContent  Also log question and answer texts.
     * @return self
     */
    public function logger(LoggerInterface $logger, bool $logContent = false): self
    {
        $this->events->onAll(new LogListener($logger, $logContent));

        return $this;
    }

    /**
     * Get the event listeners.
     *
     * @return EventDispatcher
     */
    public function events(): EventDispatcher
    {
        return $this->events;
    }

    /**
     * Keep cut documents between requests (strategy).
     *
     * @param  IndexCacheInterface|null  $cache  FileIndexCache..., null to stop.
     * @return self
     */
    public function indexCache(?IndexCacheInterface $cache): self
    {
        $this->knowledge ??= new KnowledgeBase;
        $this->knowledge->useCache($cache);

        return $this;
    }

    /**
     * Send an event to the listeners.
     *
     * @param  Event  $event  Which moment.
     * @param  string  $question  Clean question.
     * @param  int|float  $start  hrtime() at the start.
     * @param  list<Source>|null  $sources  Found extracts.
     * @param  Answer|null  $answer  The answer.
     * @param  GuardResult|null  $guard  Guard decision.
     * @param  Throwable|null  $error  The error.
     * @return void
     */
    private function emit(
        Event $event,
        string $question,
        int|float $start,
        ?array $sources = null,
        ?Answer $answer = null,
        ?GuardResult $guard = null,
        ?Throwable $error = null,
    ): void {
        if ($this->events->count($event) === 0) {
            return;
        }

        $this->events->emit(new ChatEvent(
            $event,
            $question,
            $this->conversation->id,
            (hrtime(true) - $start) / 1e6,
            $sources,
            $answer,
            $guard,
            $error,
        ));
    }

    /**
     * Ask the model and build the answer.
     *
     * @param  string  $question  Clean question.
     * @param  list<Source>|null  $sources  Found extracts.
     * @param  (callable(string): void)|null  $onText  Gets text pieces, null to wait.
     * @return Answer Marked refused when the model refused.
     *
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     */
    private function callModel(string $question, ?array $sources, ?callable $onText): Answer
    {
        $prompt = $this->promptBuilder->build($this->persona, $this->scope, $sources);
        $messages = $this->builder->build($question, $this->conversation, $prompt);

        $response = $onText !== null && $this->provider instanceof StreamingProviderInterface
            ? $this->provider->stream($messages, $this->options, $onText)
            : $this->provider->chat($messages, $this->options);

        $answer = Answer::fromResponse($question, $response, $sources ?? []);

        // The model may refuse by itself
        if ($this->isRefusalText($answer->content)) {
            return $answer->asRefused(GuardResult::MODEL);
        }

        return $answer;
    }

    /**
     * Tell if a reply is the refusal message.
     *
     * @param  string  $content  Model reply.
     * @return bool
     */
    private function isRefusalText(string $content): bool
    {
        $clean = fn (string $text) => mb_strtolower(trim($text, " \t\n\r\0\x0B\"'«»“”"));

        return $clean($content) === $clean($this->scope->refusalMessage);
    }

    /**
     * Get the store or fail.
     *
     * @param  string  $method  Calling method name.
     * @return ConversationStoreInterface
     *
     * @throws StorageException When no store is set.
     */
    private function requireStore(string $method): ConversationStoreInterface
    {
        return $this->store ?? throw StorageException::noStore($method);
    }
}
