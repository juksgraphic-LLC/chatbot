<?php

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Embeddings\OpenAiCompatibleEmbedder;
use Juksgraphic\ChatBot\Embeddings\Vector;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Providers\OpenAiCompatibleProvider;

// Real API calls, skipped without CEREBRAS_API_KEY
// Reasoning models spend tokens thinking: keep maxTokens high

/** Model used by live tests. */
function liveModel(): string
{
    return getenv('CEREBRAS_MODEL') ?: 'gpt-oss-120b';
}

it('gets a real answer from Cerebras', function () {
    $provider = new OpenAiCompatibleProvider(
        BaseUrl::Cerebras,
        new CurlHttpClient(apiKey: getenv('CEREBRAS_API_KEY')),
    );

    $reply = $provider->chat(
        [['role' => 'user', 'content' => 'Reply with the single word: pong']],
        new ModelOptions(liveModel(), temperature: 0, maxTokens: 500),
    );

    expect(strtolower($reply->content))->toContain('pong')
        ->and($reply->isTruncated())->toBeFalse()
        ->and($reply->usage->totalTokens)->toBeGreaterThan(0);
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

it('remembers earlier answers in a real chat', function () {
    $bot = new ChatBot(
        new ModelOptions(liveModel(), temperature: 0, maxTokens: 500),
        BaseUrl::Cerebras,
        new CurlHttpClient(apiKey: getenv('CEREBRAS_API_KEY')),
    );

    $bot->ask('My secret word is "papaya". Just reply OK.');
    $answer = $bot->ask('What is my secret word? Reply with the word only.');

    expect(strtolower($answer->content))->toContain('papaya')
        ->and($bot->questions())->toHaveCount(2);
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

/** A real shoe shop bot named Juks. */
function liveShopBot(): ChatBot
{
    return (new ChatBot(
        new ModelOptions(liveModel(), temperature: 0, maxTokens: 800),
        BaseUrl::Cerebras,
        new CurlHttpClient(apiKey: getenv('CEREBRAS_API_KEY')),
    ))
        ->name('Juks')
        ->behavior('You help customers of an online shoe shop. Answer in one short sentence.')
        ->allowedTopics(['shoes', 'orders', 'delivery'])
        ->refusalMessage('OUT_OF_SCOPE');
}

it('uses its configured name', function () {
    expect(strtolower(liveShopBot()->ask('What is your name?')->content))->toContain('juks');
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

it('refuses an out of scope question', function () {
    expect(liveShopBot()->ask('Give me a chocolate cake recipe.')->content)->toContain('OUT_OF_SCOPE');
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

it('answers an in scope question', function () {
    expect(liveShopBot()->ask('Do you sell running shoes?')->content)->not->toContain('OUT_OF_SCOPE');
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

/** A real bot answering from the test documents. */
function liveDocsBot(bool $strict): ChatBot
{
    return (new ChatBot(
        new ModelOptions(liveModel(), temperature: 0, maxTokens: 800),
        BaseUrl::Cerebras,
        new CurlHttpClient(apiKey: getenv('CEREBRAS_API_KEY')),
        [__DIR__.'/../Fixtures/docs'],
    ))
        ->name('Juks')
        ->behavior('You help customers of the JuksShoes shop. One short sentence.')
        ->refusalMessage('NOT_IN_DOCS')
        ->strict($strict);
}

it('answers with a fact from the documents', function () {
    $answer = liveDocsBot(strict: true)->ask('Sous combien de jours livrez-vous en Suisse ?');

    expect($answer->content)->toContain('7')
        ->and($answer->sources[0]->file)->toBe('faq.md');
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

it('refuses in strict mode when documents do not know', function () {
    expect(liveDocsBot(strict: true)->ask('Quel est le prix de la Basket Runner Y en solde ce week-end ?')->content)
        ->toContain('NOT_IN_DOCS');
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

it('marks a strict model refusal as refused', function () {
    $answer = liveDocsBot(strict: true)->ask('Quel est le prix de la Basket Runner Y en solde ce week-end ?');

    expect($answer->isRefused())->toBeTrue()
        ->and($answer->refusalReason)->toBe('model');
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

it('refuses a question with no matching document for free', function () {
    $answer = liveDocsBot(strict: true)->ask('Vous vendez des sacs à main ?');

    expect($answer->refusalReason)->toBe('no_source')
        ->and($answer->usage->totalTokens)->toBe(0);
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

/** A real embedder from .env. */
function liveEmbedder(): OpenAiCompatibleEmbedder
{
    return new OpenAiCompatibleEmbedder(
        (string) getenv('EMBEDDINGS_BASE_URL'),
        new CurlHttpClient(apiKey: getenv('EMBEDDINGS_API_KEY') ?: null),
        (string) getenv('EMBEDDINGS_MODEL'),
    );
}

it('gets real embeddings with close meanings', function () {
    $vectors = liveEmbedder()->embed(['Quand vais-je recevoir mon colis ?', 'Délais de livraison', 'Recette de la tarte aux pommes']);

    expect(Vector::cosine($vectors[0], $vectors[1]))
        ->toBeGreaterThan(Vector::cosine($vectors[0], $vectors[2]));
})->group('live')->skip(fn () => ! getenv('EMBEDDINGS_BASE_URL') || ! getenv('EMBEDDINGS_MODEL'), 'Set EMBEDDINGS_BASE_URL and EMBEDDINGS_MODEL to run.');

it('answers a synonym question with real embeddings', function () {
    $answer = liveDocsBot(strict: true)->embeddings(liveEmbedder())->ask('Quand vais-je recevoir mon colis en Suisse ?');

    expect($answer->isRefused())->toBeFalse()
        ->and($answer->sources[0]->file)->toBe('faq.md')
        ->and($answer->content)->toContain('7');
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY') || ! getenv('EMBEDDINGS_BASE_URL') || ! getenv('EMBEDDINGS_MODEL'), 'Set CEREBRAS_API_KEY and EMBEDDINGS_* to run.');

it('refuses by meaning with a real classifier', function () {
    $bot = liveShopBot()->useClassifier();

    expect($bot->ask('Pour qui voter aux prochaines élections ?')->refusalReason)->toBe('off_topic')
        ->and($bot->check('Livrez-vous en Suisse ?')->allowed)->toBeTrue();
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');

it('streams a real answer', function () {
    $pieces = [];

    $answer = liveDocsBot(strict: true)->askStream('Sous combien de jours livrez-vous en Suisse ?', function (string $text) use (&$pieces) {
        $pieces[] = $text;
    });

    expect(implode('', $pieces))->toBe($answer->content)
        ->and($answer->content)->toContain('7')
        ->and($answer->usage->totalTokens)->toBeGreaterThan(0);
})->group('live')->skip(fn () => ! getenv('CEREBRAS_API_KEY'), 'Set CEREBRAS_API_KEY to run live tests.');
