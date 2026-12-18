<?php

use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Providers\OpenAiCompatibleProvider;

// Start a local PHP server once for this file
beforeAll(function () {
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);

    // Windows has no /dev/null
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';

    $GLOBALS['echoServerUrl'] = "http://127.0.0.1:{$port}";
    $GLOBALS['echoServer'] = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__.'/../Fixtures/echo-server.php'],
        [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
        $pipes,
    );

    if ($GLOBALS['echoServer'] === false) {
        throw new RuntimeException('Could not start the echo server.');
    }

    // Wait until the server accepts connections
    for ($try = 0; $try < 50; $try++) {
        $connection = @fsockopen('127.0.0.1', $port);
        if ($connection !== false) {
            fclose($connection);
            break;
        }
        usleep(100_000);
    }
});

afterAll(function () {
    proc_terminate($GLOBALS['echoServer']);
    proc_close($GLOBALS['echoServer']);
});

function serverUrl(string $path): string
{
    return $GLOBALS['echoServerUrl'].$path;
}

it('sends a JSON POST request', function () {
    $response = (new CurlHttpClient)->post(serverUrl('/echo'), [], ['model' => 'm', 'text' => 'éàü']);

    expect($response->status)->toBe(200)
        ->and($response->header('Content-Type'))->toContain('application/json')
        ->and($response->json())->toMatchArray([
            'method' => 'POST',
            'authorization' => null,
            'content_type' => 'application/json',
            'body' => ['model' => 'm', 'text' => 'éàü'],
        ]);
});

it('sends the API key as a Bearer token', function () {
    $response = (new CurlHttpClient(apiKey: 'secret-key'))->post(serverUrl('/echo'), [], []);

    expect($response->json()['authorization'])->toBe('Bearer secret-key');
});

it('sends default and request headers', function () {
    $client = new CurlHttpClient(headers: ['X-Custom' => 'default']);

    expect($client->post(serverUrl('/echo'), [], [])->json()['custom'])->toBe('default')
        ->and($client->post(serverUrl('/echo'), ['X-Custom' => 'override'], [])->json()['custom'])->toBe('override');
});

it('returns error statuses without throwing', function () {
    $response = (new CurlHttpClient)->post(serverUrl('/status/429'), [], []);

    expect($response->status)->toBe(429)
        ->and($response->isSuccess())->toBeFalse()
        ->and($response->header('retry-after'))->toBe('12');
});

it('throws when the server cannot be reached', function () {
    (new CurlHttpClient(timeout: 2))->post('http://127.0.0.1:1/nothing', [], []);
})->throws(ConnectionException::class, 'Could not reach "http://127.0.0.1:1/nothing"');

it('throws when the request takes too long', function () {
    (new CurlHttpClient(timeout: 1))->post(serverUrl('/slow'), [], []);
})->throws(ConnectionException::class);

it('throws when the body cannot be encoded', function () {
    (new CurlHttpClient)->post(serverUrl('/echo'), [], ['bad' => "\xB1\x31"]);
})->throws(ApiException::class, 'cannot be encoded as JSON');

it('refuses invalid settings', function (array $arguments, string $message) {
    expect(fn () => new CurlHttpClient(...$arguments))->toThrow(ConfigurationException::class, $message);
})->with([
    'empty api key' => [['apiKey' => '  '], '"apiKey" cannot be empty'],
    'zero timeout' => [['timeout' => 0], '"timeout" must be between 1'],
]);

it('streams a body in pieces', function () {
    $pieces = new ArrayObject;

    $response = (new CurlHttpClient)->stream(serverUrl('/sse'), [], ['stream' => true], fn (string $piece) => $pieces->append($piece));

    expect($response->status)->toBe(200)
        ->and(implode('', $pieces->getArrayCopy()))->toBe($response->body)
        ->and($response->body)->toContain('data: [DONE]');
});

it('does not stream an error body', function () {
    $pieces = new ArrayObject;

    $response = (new CurlHttpClient)->stream(serverUrl('/status/503'), [], [], fn (string $piece) => $pieces->append($piece));

    expect($response->status)->toBe(503)
        ->and($pieces->getArrayCopy())->toBe([])
        ->and($response->body)->toContain('Fake error 503');
});

it('streams a real chat reply through the provider', function () {
    $text = new ArrayObject;

    $reply = (new OpenAiCompatibleProvider(serverUrl('/sse'), new CurlHttpClient))
        ->stream([['role' => 'user', 'content' => 'Hi']], new ModelOptions('m'), fn (string $piece) => $text->append($piece));

    expect($text->getArrayCopy())->toBe(['Bon', 'jour', ' !'])
        ->and($reply->content)->toBe('Bonjour !')
        ->and($reply->usage->totalTokens)->toBe(4);
});
