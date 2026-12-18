<?php

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Contracts\HttpClientInterface;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\RateLimitException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Http\HttpResponse;
use Juksgraphic\ChatBot\Http\RetryingHttpClient;
use Juksgraphic\ChatBot\Providers\OpenAiCompatibleProvider;
use Juksgraphic\ChatBot\Providers\SseParser;

// ---------- SseParser ----------

it('cuts events even when split in pieces', function () {
    $parser = new SseParser;

    expect($parser->feed('data: {"a"'))->toBe([])
        ->and($parser->feed(":1}\n\ndata: [DONE]\n"))->toBe(['{"a":1}'])
        ->and($parser->feed("\n"))->toBe(['[DONE]']);
});

it('reads CRLF, comments and multi-line data', function () {
    $events = (new SseParser)->feed(": keep-alive\r\n\r\nevent: x\r\ndata: one\r\ndata: two\r\n\r\n");

    expect($events)->toBe(["one\ntwo"]);
});

it('gives the last event without a blank line on finish', function () {
    $parser = new SseParser;
    $parser->feed('data: last');

    expect($parser->finish())->toBe(['last'])
        ->and($parser->finish())->toBe([]);
});

// ---------- Provider stream ----------

/** A streaming provider with a fake client. */
function streamingProvider(FakeHttpClient $client): OpenAiCompatibleProvider
{
    return new OpenAiCompatibleProvider(BaseUrl::Cerebras, $client);
}

it('streams text pieces and returns the full reply', function () {
    $client = new FakeHttpClient([FakeHttpClient::sse(['Bon', 'jour', ' à vous'], ['prompt_tokens' => 5, 'completion_tokens' => 4, 'total_tokens' => 9])]);
    $pieces = new ArrayObject;

    $reply = streamingProvider($client)->stream([['role' => 'user', 'content' => 'Hi']], new ModelOptions('m'), fn (string $text) => $pieces->append($text));

    expect($pieces->getArrayCopy())->toBe(['Bon', 'jour', ' à vous'])
        ->and($reply->content)->toBe('Bonjour à vous')
        ->and($reply->model)->toBe('fake-model')
        ->and($reply->finishReason)->toBe('stop')
        ->and($reply->usage->totalTokens)->toBe(9)
        ->and($client->lastRequest()['body'])->toMatchArray(['stream' => true, 'stream_options' => ['include_usage' => true]])
        ->and($client->lastRequest()['headers'])->toBe(['Accept' => 'text/event-stream']);
});

it('skips reasoning text', function () {
    $body = 'data: '.json_encode(['choices' => [['delta' => ['reasoning' => 'thinking...']]]])."\n\n"
        .'data: '.json_encode(['choices' => [['delta' => ['content' => 'Yes']]]])."\n\n";
    $client = new FakeHttpClient([new HttpResponse(200, $body)]);

    $reply = streamingProvider($client)->stream([['role' => 'user', 'content' => 'Q']], new ModelOptions('m'), fn () => null);

    expect($reply->content)->toBe('Yes');
});

it('marks a cut stream as truncated', function () {
    $client = new FakeHttpClient([FakeHttpClient::sse(['Too lo'], finishReason: 'length')]);

    expect(streamingProvider($client)->stream([['role' => 'user', 'content' => 'Q']], new ModelOptions('m'), fn () => null)->isTruncated())->toBeTrue();
});

it('throws on error statuses without any text', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(['message' => 'slow down'], 429, ['retry-after' => '7'])]);
    $pieces = new ArrayObject;

    try {
        streamingProvider($client)->stream([['role' => 'user', 'content' => 'Q']], new ModelOptions('m'), fn (string $text) => $pieces->append($text));
        $this->fail('No exception');
    } catch (RateLimitException $error) {
        expect($error->retryAfter)->toBe(7)
            ->and($pieces->getArrayCopy())->toBe([]);
    }
});

it('refuses a broken event', function () {
    $client = new FakeHttpClient([new HttpResponse(200, "data: {oops\n\n")]);

    streamingProvider($client)->stream([['role' => 'user', 'content' => 'Q']], new ModelOptions('m'), fn () => null);
})->throws(ApiException::class, 'not JSON');

it('needs a client that can stream', function () {
    $plain = new class implements HttpClientInterface
    {
        public function post(string $url, array $headers, array $body): HttpResponse
        {
            return new HttpResponse(200, '{}');
        }
    };

    (new OpenAiCompatibleProvider(BaseUrl::Cerebras, $plain))->stream([['role' => 'user', 'content' => 'Q']], new ModelOptions('m'), fn () => null);
})->throws(ConfigurationException::class, 'StreamingHttpClientInterface');

it('retries a stream that fails before any text', function () {
    $client = new FakeHttpClient([FakeHttpClient::response([], 503), FakeHttpClient::sse(['OK'])]);
    $pieces = new ArrayObject;

    $reply = (new OpenAiCompatibleProvider(BaseUrl::Cerebras, new RetryingHttpClient($client, sleep: fn () => null)))
        ->stream([['role' => 'user', 'content' => 'Q']], new ModelOptions('m'), fn (string $text) => $pieces->append($text));

    expect($reply->content)->toBe('OK')
        ->and($pieces->getArrayCopy())->toBe(['OK'])
        ->and($client->requests())->toHaveCount(2);
});
