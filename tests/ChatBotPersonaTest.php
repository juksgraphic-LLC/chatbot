<?php

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\Persona;
use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Contracts\PromptBuilderInterface;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;

/** A chatbot whose fake client always says OK. */
function personaBot(?FakeHttpClient $client = null): ChatBot
{
    $client ??= new FakeHttpClient;
    $client->push(FakeHttpClient::response(apiReply('OK')));

    return new ChatBot('m', BaseUrl::Cerebras, $client);
}

it('uses a default name', function () {
    expect(personaBot()->systemPrompt())->toContain('You are '.ChatBot::DEFAULT_NAME.',');
});

it('sends the system prompt first', function () {
    $client = new FakeHttpClient;
    $bot = personaBot($client)->name('Juks');

    $bot->ask('Hi');

    expect($client->lastRequest()['body']['messages'][0])->toBe([
        'role' => 'system',
        'content' => $bot->systemPrompt(),
    ]);
});

it('builds the prompt from fluent settings', function () {
    $prompt = personaBot()
        ->name('Juks')
        ->behavior('Be short.')
        ->language('fr')
        ->allowedTopics(['shoes'])
        ->forbiddenTopics(['politics'])
        ->refusalMessage('Hors sujet.')
        ->systemPrompt();

    expect($prompt)
        ->toContain('You are Juks,')
        ->toContain("# Behavior\nBe short.")
        ->toContain('this language: fr')
        ->toContain('- shoes')
        ->toContain('- politics')
        ->toContain('"Hors sujet."');
});

it('accepts whole persona and scope objects', function () {
    $bot = personaBot()
        ->persona(new Persona('Max', 'Be funny.'))
        ->scope(new Scope(allowedTopics: ['cars']));

    expect($bot->config()['persona']['name'])->toBe('Max')
        ->and($bot->config()['scope']['allowedTopics'])->toBe(['cars']);
});

it('exports and applies the config', function () {
    $source = personaBot()->name('Juks')->allowedTopics(['shoes'])->strict()->temperature(0.7)->historyLimit(4);

    $copy = personaBot()->configure($source->config());

    expect($copy->config())->toBe($source->config())
        ->and($copy->systemPrompt())->toBe($source->systemPrompt());
});

it('merges a partial config', function () {
    $bot = personaBot()->name('Juks')->behavior('Be short.');

    $bot->configure([
        'persona' => ['behavior' => 'Be very polite.'],
        'options' => ['maxTokens' => 300],
    ]);

    expect($bot->config()['persona'])->toMatchArray(['name' => 'Juks', 'behavior' => 'Be very polite.'])
        ->and($bot->options()->maxTokens)->toBe(300)
        ->and($bot->options()->model)->toBe('m');
});

it('refuses unknown or invalid config', function (array $config, string $message) {
    expect(fn () => personaBot()->configure($config))->toThrow(ConfigurationException::class, $message);
})->with([
    'unknown key' => [['colour' => 'blue'], '"colour" is invalid'],
    'empty name' => [['persona' => ['name' => '']], '"name" cannot be empty'],
    'bad temperature' => [['options' => ['temperature' => 9]], '"temperature" must be between'],
    'negative history' => [['historyLimit' => -2], '"historyLimit" must be between'],
]);

it('refuses an empty name or refusal message', function () {
    expect(fn () => personaBot()->name(' '))->toThrow(ConfigurationException::class)
        ->and(fn () => personaBot()->refusalMessage(''))->toThrow(ConfigurationException::class);
});

it('can use another prompt builder', function () {
    $client = new FakeHttpClient;
    $builder = new class implements PromptBuilderInterface
    {
        public function build(Persona $persona, Scope $scope, ?array $sources = null): string
        {
            return "Custom prompt for {$persona->name}";
        }
    };

    personaBot($client)->name('Juks')->usePromptBuilder($builder)->ask('Hi');

    expect($client->lastRequest()['body']['messages'][0]['content'])->toBe('Custom prompt for Juks');
});
