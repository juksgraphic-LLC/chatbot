<?php

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Contracts\ProviderInterface;
use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Providers\ChatResponse;
use Juksgraphic\ChatBot\Providers\Usage;

/**
 * Messages sent, without the system prompt.
 *
 * @return list<array{role: string, content: string}>
 */
function sentMessages(FakeHttpClient $client): array
{
    $messages = $client->lastRequest()['body']['messages'];
    expect($messages[0]['role'])->toBe('system');

    return array_slice($messages, 1);
}

/** A chatbot with a fake client that answers in order. */
function fakeBot(FakeHttpClient $client, string ...$replies): ChatBot
{
    foreach ($replies as $reply) {
        $client->push(FakeHttpClient::response(apiReply($reply)));
    }

    return new ChatBot('llama-3.3-70b', BaseUrl::Cerebras, $client);
}

it('asks a question and returns an answer', function () {
    $client = new FakeHttpClient;
    $answer = fakeBot($client, 'Hello!')->ask('  Hi  ');

    expect($answer)->toBeInstanceOf(Answer::class)
        ->and($answer->question)->toBe('Hi')
        ->and($answer->content)->toBe('Hello!')
        ->and($client->lastRequest()['url'])->toBe('https://api.cerebras.ai/v1/chat/completions')
        ->and($client->lastRequest()['body']['model'])->toBe('llama-3.3-70b')
        ->and(sentMessages($client))->toBe([['role' => 'user', 'content' => 'Hi']]);
});

it('sends the history with the next question', function () {
    $client = new FakeHttpClient;
    $bot = fakeBot($client, 'Nice to meet you, Kim.', 'Your name is Kim.');

    $bot->ask('My name is Kim.');
    $bot->ask('What is my name?');

    expect(sentMessages($client))->toBe([
        ['role' => 'user', 'content' => 'My name is Kim.'],
        ['role' => 'assistant', 'content' => 'Nice to meet you, Kim.'],
        ['role' => 'user', 'content' => 'What is my name?'],
    ]);
});

it('lists questions and answers as arrays', function () {
    $bot = fakeBot(new FakeHttpClient, 'A1', 'A2');

    $bot->ask('Q1');
    $bot->ask('Q2');

    expect($bot->questions())->toBe(['Q1', 'Q2'])
        ->and($bot->answers())->toHaveCount(2)
        ->and($bot->answers()[1])->toMatchArray(['question' => 'Q2', 'answer' => 'A2', 'model' => 'llama-3.3-70b'])
        ->and(json_encode($bot->answers()))->toBeJson()
        ->and($bot->lastAnswer()->content)->toBe('A2');
});

it('is empty before the first question', function () {
    $bot = fakeBot(new FakeHttpClient);

    expect($bot->answers())->toBe([])
        ->and($bot->questions())->toBe([])
        ->and($bot->lastAnswer())->toBeNull()
        ->and($bot->history()->isEmpty())->toBeTrue();
});

it('refuses an empty question without calling the API', function () {
    $client = new FakeHttpClient;

    expect(fn () => fakeBot($client)->ask('   '))->toThrow(ConfigurationException::class, '"question" cannot be empty')
        ->and($client->requests())->toBe([]);
});

it('does not save a failed question', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(['message' => 'Down'], 500)]);
    $bot = new ChatBot('m', BaseUrl::Cerebras, $client);

    expect(fn () => $bot->ask('Hi'))->toThrow(ApiException::class)
        ->and($bot->questions())->toBe([]);
});

it('limits the history sent to the model', function () {
    $client = new FakeHttpClient;
    $bot = fakeBot($client, 'A1', 'A2', 'A3')->historyLimit(1);

    $bot->ask('Q1');
    $bot->ask('Q2');
    $bot->ask('Q3');

    expect(sentMessages($client))->toHaveCount(3)
        ->and(sentMessages($client)[0]['content'])->toBe('Q2')
        ->and($bot->questions())->toBe(['Q1', 'Q2', 'Q3']);
});

it('starts a new conversation on reset', function () {
    $client = new FakeHttpClient;
    $bot = fakeBot($client, 'A1', 'A2');

    $bot->ask('Q1');
    $oldId = $bot->history()->id;
    $bot->reset()->ask('Q2');

    expect($bot->questions())->toBe(['Q2'])
        ->and($bot->history()->id)->not->toBe($oldId)
        ->and(sentMessages($client))->toHaveCount(1);
});

it('changes model settings fluently', function () {
    $client = new FakeHttpClient;
    $bot = fakeBot($client, 'A')->temperature(0.9)->maxTokens(50);

    $bot->ask('Q');

    expect($client->lastRequest()['body'])->toMatchArray(['temperature' => 0.9, 'max_completion_tokens' => 50])
        ->and($bot->options()->temperature)->toBe(0.9);
});

it('accepts full model options', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply())]);
    $bot = new ChatBot(new ModelOptions('gpt-4o-mini', seed: 1), BaseUrl::OpenAI, $client);

    $bot->ask('Q');

    expect($client->lastRequest()['body'])->toMatchArray(['model' => 'gpt-4o-mini', 'seed' => 1]);
});

it('can use another provider', function () {
    $provider = new class implements ProviderInterface
    {
        public function chat(array $messages, ModelOptions $options): ChatResponse
        {
            return new ChatResponse('From custom provider', 'custom', 'stop', new Usage);
        }
    };

    $bot = (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient))->useProvider($provider);

    expect($bot->ask('Q')->content)->toBe('From custom provider');
});

it('keeps the knowledge files', function () {
    $docs = __DIR__.'/Fixtures/docs';
    $bot = new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient, ["{$docs}/faq.md", "{$docs}/horaires.txt"]);

    expect($bot->files())->toBe(['faq.md' => "{$docs}/faq.md", 'horaires.txt' => "{$docs}/horaires.txt"]);
});

it('refuses invalid settings', function () {
    expect(fn () => new ChatBot('', BaseUrl::Cerebras, new FakeHttpClient))->toThrow(ConfigurationException::class)
        ->and(fn () => new ChatBot('m', 'bad url', new FakeHttpClient))->toThrow(ConfigurationException::class)
        ->and(fn () => fakeBot(new FakeHttpClient)->historyLimit(-1))->toThrow(ConfigurationException::class)
        ->and(fn () => fakeBot(new FakeHttpClient)->temperature(3))->toThrow(ConfigurationException::class);
});
