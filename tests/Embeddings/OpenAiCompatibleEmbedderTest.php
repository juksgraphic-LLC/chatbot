<?php

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Embeddings\OpenAiCompatibleEmbedder;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\AuthenticationException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\RateLimitException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;

/**
 * A typical embeddings API reply.
 *
 * @param  list<list<float>>  $vectors  Vectors to return.
 * @return array<string, mixed>
 */
function embedReply(array $vectors): array
{
    return [
        'object' => 'list',
        'data' => array_map(fn (array $vector, int $index) => ['object' => 'embedding', 'index' => $index, 'embedding' => $vector], $vectors, array_keys($vectors)),
        'model' => 'text-embedding-3-small',
        'usage' => ['prompt_tokens' => 5, 'total_tokens' => 5],
    ];
}

it('sends texts to /embeddings and reads the vectors', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(embedReply([[0.1, 0.2], [0.3, 0.4]]))]);
    $embedder = new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, 'text-embedding-3-small');

    expect($embedder->embed(['a', 'b']))->toBe([[0.1, 0.2], [0.3, 0.4]])
        ->and($client->lastRequest()['url'])->toBe('https://api.openai.com/v1/embeddings')
        ->and($client->lastRequest()['body'])->toBe(['model' => 'text-embedding-3-small', 'input' => ['a', 'b']]);
});

it('sends dimensions and names the model with them', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(embedReply([[1.0]]))]);
    $embedder = new OpenAiCompatibleEmbedder('http://localhost:11434/v1/', $client, 'm', dimensions: 256);

    $embedder->embed(['a']);

    expect($client->lastRequest()['body']['dimensions'])->toBe(256)
        ->and($client->lastRequest()['url'])->toBe('http://localhost:11434/v1/embeddings')
        ->and($embedder->name())->toBe('m:256')
        ->and((new OpenAiCompatibleEmbedder(BaseUrl::Ollama, $client, 'nomic-embed-text'))->name())->toBe('nomic-embed-text');
});

it('sends large lists in batches', function () {
    $client = new FakeHttpClient([
        FakeHttpClient::response(embedReply([[1.0], [2.0]])),
        FakeHttpClient::response(embedReply([[3.0], [4.0]])),
        FakeHttpClient::response(embedReply([[5.0]])),
    ]);

    $vectors = (new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, 'm', batchSize: 2))->embed(['a', 'b', 'c', 'd', 'e']);

    expect($vectors)->toBe([[1.0], [2.0], [3.0], [4.0], [5.0]])
        ->and(array_map(fn (array $request) => $request['body']['input'], $client->requests()))->toBe([['a', 'b'], ['c', 'd'], ['e']]);
});

it('keeps the text order even when the API mixes it', function () {
    $reply = embedReply([[1.0], [2.0]]);
    $reply['data'] = array_reverse($reply['data']);

    $client = new FakeHttpClient([FakeHttpClient::response($reply)]);

    expect((new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, 'm'))->embed(['a', 'b']))->toBe([[1.0], [2.0]]);
});

it('returns nothing for no text, without a request', function () {
    $client = new FakeHttpClient;

    expect((new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, 'm'))->embed([]))->toBe([])
        ->and($client->requests())->toBe([]);
});

it('turns error statuses into exceptions', function (int $status, string $class) {
    $client = new FakeHttpClient([FakeHttpClient::response(['error' => ['message' => 'nope']], $status)]);

    (new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, 'm'))->embed(['a']);
})->throws(ApiException::class)->with([
    'bad key' => [401, AuthenticationException::class],
    'rate limit' => [429, RateLimitException::class],
    'server' => [500, ApiException::class],
]);

it('refuses a reply with a wrong count or bad vectors', function (array $reply) {
    $client = new FakeHttpClient([FakeHttpClient::response($reply)]);

    (new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, 'm'))->embed(['a', 'b']);
})->throws(ApiException::class, 'The API response is invalid')->with([
    'no data' => [['object' => 'list']],
    'one vector for two texts' => [embedReply([[1.0]])],
    'text in vector' => [embedReply([[1.0], ['x']])],
    'empty vector' => [embedReply([[1.0], []])],
]);

it('checks its settings', function (Closure $build) {
    $build(new FakeHttpClient);
})->throws(ConfigurationException::class)->with([
    'empty model' => [fn ($client) => new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, ' ')],
    'batch 0' => [fn ($client) => new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, 'm', batchSize: 0)],
    'dimensions 0' => [fn ($client) => new OpenAiCompatibleEmbedder(BaseUrl::OpenAI, $client, 'm', dimensions: 0)],
    'bad URL' => [fn ($client) => new OpenAiCompatibleEmbedder('ftp://x', $client, 'm')],
]);
