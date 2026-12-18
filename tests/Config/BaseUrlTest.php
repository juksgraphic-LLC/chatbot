<?php

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

it('resolves known providers', function () {
    expect(BaseUrl::resolve(BaseUrl::Cerebras))->toBe('https://api.cerebras.ai/v1')
        ->and(BaseUrl::resolve(BaseUrl::OpenAI))->toBe('https://api.openai.com/v1')
        ->and(BaseUrl::resolve(BaseUrl::Gemini))->toBe('https://generativelanguage.googleapis.com/v1beta/openai');
});

it('cleans a custom URL', function () {
    expect(BaseUrl::resolve('  http://localhost:11434/v1/  '))->toBe('http://localhost:11434/v1');
});

it('refuses an empty URL', function () {
    BaseUrl::resolve('  ');
})->throws(ConfigurationException::class, '"baseUrl" cannot be empty');

it('refuses invalid URLs', function (string $url) {
    expect(fn () => BaseUrl::resolve($url))->toThrow(ConfigurationException::class, 'not a valid http(s) URL');
})->with([
    'no scheme' => 'api.cerebras.ai/v1',
    'ftp scheme' => 'ftp://example.com',
    'random text' => 'hello world',
]);
