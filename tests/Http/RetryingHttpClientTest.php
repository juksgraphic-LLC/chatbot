<?php

use Juksgraphic\ChatBot\Contracts\HttpClientInterface;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Http\HttpResponse;
use Juksgraphic\ChatBot\Http\RetryingHttpClient;
use Juksgraphic\ChatBot\Tests\Support\ArrayLogger;

/**
 * A retrying client that records its waits.
 *
 * @param  HttpClientInterface  $client  Inner client.
 * @param  ArrayObject<int, float>  $waits  Gets each wait.
 * @param  int  $retries  Extra tries.
 */
function retrying(HttpClientInterface $client, ArrayObject $waits, int $retries = 2, ?ArrayLogger $logger = null): RetryingHttpClient
{
    return new RetryingHttpClient($client, $retries, 0.5, 30.0, $logger ?? new ArrayLogger, fn (float $seconds) => $waits->append($seconds));
}

it('returns a success at once', function () {
    $waits = new ArrayObject;
    $client = new FakeHttpClient([FakeHttpClient::response(['ok' => true])]);

    expect(retrying($client, $waits)->post('u', [], [])->status)->toBe(200)
        ->and($waits->getArrayCopy())->toBe([])
        ->and($client->requests())->toHaveCount(1);
});

it('retries server errors with a doubling wait', function () {
    $waits = new ArrayObject;
    $client = new FakeHttpClient([
        FakeHttpClient::response([], 503),
        FakeHttpClient::response([], 500),
        FakeHttpClient::response(['ok' => true]),
    ]);

    expect(retrying($client, $waits)->post('u', [], ['a' => 1])->status)->toBe(200)
        ->and($waits->getArrayCopy())->toBe([0.5, 1.0])
        ->and(array_column($client->requests(), 'body'))->toBe([['a' => 1], ['a' => 1], ['a' => 1]]);
});

it('returns the last error response when tries run out', function () {
    $waits = new ArrayObject;
    $client = new FakeHttpClient(array_fill(0, 3, FakeHttpClient::response([], 502)));

    expect(retrying($client, $waits)->post('u', [], [])->status)->toBe(502)
        ->and($client->requests())->toHaveCount(3);
});

it('does not retry client errors', function (int $status) {
    $waits = new ArrayObject;
    $client = new FakeHttpClient([FakeHttpClient::response([], $status)]);

    expect(retrying($client, $waits)->post('u', [], [])->status)->toBe($status)
        ->and($waits->getArrayCopy())->toBe([]);
})->with([400, 401, 404, 422]);

it('waits what Retry-After says', function () {
    $waits = new ArrayObject;
    $client = new FakeHttpClient([
        FakeHttpClient::response([], 429, ['Retry-After' => '3']),
        FakeHttpClient::response(['ok' => true]),
    ]);

    retrying($client, $waits)->post('u', [], []);

    expect($waits->getArrayCopy())->toBe([3.0]);
});

it('does not wait a Retry-After longer than the limit', function () {
    $waits = new ArrayObject;
    $client = new FakeHttpClient([FakeHttpClient::response([], 429, ['Retry-After' => '120'])]);

    expect(retrying($client, $waits)->post('u', [], [])->status)->toBe(429)
        ->and($waits->getArrayCopy())->toBe([]);
});

it('retries network errors, then gives up', function () {
    $waits = new ArrayObject;
    $failing = new class implements HttpClientInterface
    {
        public int $calls = 0;

        public function post(string $url, array $headers, array $body): HttpResponse
        {
            $this->calls++;

            throw ConnectionException::failed($url, 'timeout');
        }
    };

    expect(fn () => retrying($failing, $waits, retries: 3)->post('https://api.test', [], []))->toThrow(ConnectionException::class)
        ->and($failing->calls)->toBe(4)
        ->and($waits->getArrayCopy())->toBe([0.5, 1.0, 2.0]);
});

it('logs a warning for each retry', function () {
    $logger = new ArrayLogger;
    $client = new FakeHttpClient([FakeHttpClient::response([], 500), FakeHttpClient::response(['ok' => true])]);

    retrying($client, new ArrayObject, logger: $logger)->post('https://api.test/chat', [], []);

    expect($logger->lines())->toBe(['warning: ChatBot: retrying API request'])
        ->and($logger->logs[0]['context'])->toMatchArray(['url' => 'https://api.test/chat', 'reason' => 'status 500', 'retry' => 1, 'wait' => 0.5]);
});

it('never tries again with 0 retries', function () {
    $client = new FakeHttpClient([FakeHttpClient::response([], 503)]);

    expect(retrying($client, new ArrayObject, retries: 0)->post('u', [], [])->status)->toBe(503);
});

it('checks its settings', function (Closure $build) {
    $build();
})->throws(ConfigurationException::class)->with([
    'negative retries' => [fn () => new RetryingHttpClient(new FakeHttpClient, -1)],
    'too many retries' => [fn () => new RetryingHttpClient(new FakeHttpClient, 11)],
    'delay above max' => [fn () => new RetryingHttpClient(new FakeHttpClient, 2, 10.0, 5.0)],
]);
