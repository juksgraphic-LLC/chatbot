<?php

use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\AuthenticationException;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;
use Juksgraphic\ChatBot\Exceptions\RateLimitException;

it('reads the OpenAI error format', function () {
    $error = ApiException::fromStatus(400, '{"error":{"message":"Bad model"}}');

    expect($error->getMessage())->toBe('API request failed with status 400: Bad model')
        ->and($error->statusCode)->toBe(400)
        ->and($error->responseBody)->toBe('{"error":{"message":"Bad model"}}');
});

it('reads the Cerebras error format', function () {
    expect(ApiException::fromStatus(404, '{"message":"Model not found","type":"not_found_error"}')->getMessage())
        ->toBe('API request failed with status 404: Model not found');
});

it('falls back to the raw body or a default text', function () {
    expect(ApiException::fromStatus(502, 'Bad gateway')->getMessage())->toEndWith(': Bad gateway')
        ->and(ApiException::fromStatus(500, '')->getMessage())->toEndWith(': empty response');
});

it('picks the right class for each status', function () {
    expect(ApiException::fromStatus(401, ''))->toBeInstanceOf(AuthenticationException::class)
        ->and(ApiException::fromStatus(429, '', 9))->toBeInstanceOf(RateLimitException::class)
        ->and(ApiException::fromStatus(429, '', 9)->retryAfter)->toBe(9)
        ->and(ApiException::fromStatus(500, ''))->toBeInstanceOf(ChatBotException::class);
});

it('builds connection errors', function () {
    expect(ConnectionException::failed('https://a.test', 'timeout')->getMessage())
        ->toBe('Could not reach "https://a.test": timeout.')
        ->and(ConnectionException::noFakeResponse())->toBeInstanceOf(ChatBotException::class);
});
