<?php

use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Http\HttpResponse;

it('returns queued responses in order', function () {
    $client = new FakeHttpClient([
        FakeHttpClient::response(['n' => 1]),
        FakeHttpClient::response(['n' => 2], 500),
    ]);

    expect($client->post('https://a.test', [], [])->json())->toBe(['n' => 1])
        ->and($client->post('https://a.test', [], [])->status)->toBe(500);
});

it('records every request', function () {
    $client = (new FakeHttpClient)->push(new HttpResponse(200))->push(new HttpResponse(200));

    $client->post('https://a.test/one', ['X-A' => '1'], ['q' => 'hello']);
    $client->post('https://a.test/two', [], []);

    expect($client->requests())->toHaveCount(2)
        ->and($client->requests()[0])->toBe([
            'url' => 'https://a.test/one',
            'headers' => ['X-A' => '1'],
            'body' => ['q' => 'hello'],
        ])
        ->and($client->lastRequest()['url'])->toBe('https://a.test/two');
});

it('has no last request at start', function () {
    expect((new FakeHttpClient)->lastRequest())->toBeNull();
});

it('throws when no response is left', function () {
    (new FakeHttpClient)->post('https://a.test', [], []);
})->throws(ConnectionException::class, 'no response left');
