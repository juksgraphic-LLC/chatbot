<?php

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\AuthenticationException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\RateLimitException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Http\HttpResponse;
use Juksgraphic\ChatBot\Providers\OpenAiCompatibleProvider;

it('sends the request in the OpenAI format', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply())]);
    $provider = new OpenAiCompatibleProvider(BaseUrl::Cerebras, $client);

    $provider->chat(
        [['role' => 'system', 'content' => 'Be short.'], ['role' => 'user', 'content' => 'Hi']],
        new ModelOptions('llama-3.3-70b', maxTokens: 100),
    );

    expect($client->lastRequest())->toBe([
        'url' => 'https://api.cerebras.ai/v1/chat/completions',
        'headers' => [],
        'body' => [
            'model' => 'llama-3.3-70b',
            'temperature' => 0.3,
            'max_completion_tokens' => 100,
            'messages' => [
                ['role' => 'system', 'content' => 'Be short.'],
                ['role' => 'user', 'content' => 'Hi'],
            ],
        ],
    ]);
});

it('reads the model reply', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply('Bonjour !'))]);
    $provider = new OpenAiCompatibleProvider('https://my-server.test/v1/', $client);

    $reply = $provider->chat([['role' => 'user', 'content' => 'Hi']], new ModelOptions('m'));

    expect($reply->toArray())->toBe([
        'content' => 'Bonjour !',
        'model' => 'llama-3.3-70b',
        'finishReason' => 'stop',
        'usage' => ['promptTokens' => 10, 'completionTokens' => 3, 'totalTokens' => 13],
    ])->and($client->lastRequest()['url'])->toBe('https://my-server.test/v1/chat/completions');
});

it('turns error statuses into the right exception', function (int $status, string $class) {
    $client = new FakeHttpClient([FakeHttpClient::response(['error' => ['message' => 'Nope']], $status)]);
    $provider = new OpenAiCompatibleProvider(BaseUrl::OpenAI, $client);

    expect(fn () => $provider->chat([['role' => 'user', 'content' => 'Hi']], new ModelOptions('m')))
        ->toThrow($class, "API request failed with status {$status}: Nope");
})->with([
    'unauthorized' => [401, AuthenticationException::class],
    'forbidden' => [403, AuthenticationException::class],
    'rate limit' => [429, RateLimitException::class],
    'bad request' => [400, ApiException::class],
    'server error' => [500, ApiException::class],
]);

it('gives the retry delay on rate limit', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(['message' => 'Slow down'], 429, ['Retry-After' => '30'])]);
    $provider = new OpenAiCompatibleProvider(BaseUrl::Cerebras, $client);

    try {
        $provider->chat([['role' => 'user', 'content' => 'Hi']], new ModelOptions('m'));
        $this->fail('No exception thrown.');
    } catch (RateLimitException $error) {
        expect($error->retryAfter)->toBe(30)
            ->and($error->statusCode)->toBe(429)
            ->and($error->getMessage())->toContain('Slow down');
    }
});

it('throws when the reply has no choices', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(['model' => 'm'])]);
    $provider = new OpenAiCompatibleProvider(BaseUrl::Cerebras, $client);

    $provider->chat([['role' => 'user', 'content' => 'Hi']], new ModelOptions('m'));
})->throws(ApiException::class, 'missing "choices[0].message"');

it('throws when the reply is not JSON', function () {
    $client = new FakeHttpClient([new HttpResponse(200, 'not json')]);
    $provider = new OpenAiCompatibleProvider(BaseUrl::Cerebras, $client);

    $provider->chat([['role' => 'user', 'content' => 'Hi']], new ModelOptions('m'));
})->throws(ApiException::class, 'body is not a JSON object');

it('refuses bad messages before calling the API', function (array $messages, string $message) {
    $client = new FakeHttpClient;
    $provider = new OpenAiCompatibleProvider(BaseUrl::Cerebras, $client);

    expect(fn () => $provider->chat($messages, new ModelOptions('m')))
        ->toThrow(ConfigurationException::class, $message)
        ->and($client->requests())->toBe([]);
})->with([
    'no messages' => [[], '"messages" cannot be empty'],
    'unknown role' => [[['role' => 'robot', 'content' => 'x']], 'Message 0 must have a role'],
    'missing content' => [[['role' => 'user']], 'Message 0 must have a role'],
    'not an array' => [['hello'], 'Message 0 must have a role'],
]);

it('refuses an invalid base URL', function () {
    new OpenAiCompatibleProvider('nope', new FakeHttpClient);
})->throws(ConfigurationException::class);
