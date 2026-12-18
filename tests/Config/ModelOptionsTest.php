<?php

use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

it('creates options with default values', function () {
    $options = new ModelOptions('llama-3.3-70b');

    expect($options->toArray())->toBe([
        'model' => 'llama-3.3-70b',
        'temperature' => 0.3,
        'maxTokens' => 1024,
        'topP' => null,
        'stop' => [],
        'seed' => null,
    ]);
});

it('exports only filled fields for the API', function () {
    expect((new ModelOptions('llama-3.3-70b'))->toRequest())->toBe([
        'model' => 'llama-3.3-70b',
        'temperature' => 0.3,
        'max_completion_tokens' => 1024,
    ]);
});

it('exports every field for the API when set', function () {
    $options = new ModelOptions('gpt-4o-mini', 1.0, 200, 0.9, ['END'], 42);

    expect($options->toRequest())->toBe([
        'model' => 'gpt-4o-mini',
        'temperature' => 1.0,
        'max_completion_tokens' => 200,
        'top_p' => 0.9,
        'stop' => ['END'],
        'seed' => 42,
    ]);
});

it('refuses invalid values', function (array $arguments, string $message) {
    expect(fn () => new ModelOptions(...$arguments))
        ->toThrow(ConfigurationException::class, $message);
})->with([
    'empty model' => [[''], '"model" cannot be empty'],
    'temperature too low' => [['m', -0.1], '"temperature" must be between 0 and 2'],
    'temperature too high' => [['m', 2.5], '"temperature" must be between 0 and 2'],
    'zero max tokens' => [['m', 0.3, 0], '"maxTokens" must be between 1'],
    'top p too high' => [['m', 0.3, 10, 1.5], '"topP" must be between 0 and 1'],
    'too many stop words' => [['m', 0.3, 10, null, ['a', 'b', 'c', 'd', 'e']], 'at most 4 items'],
]);

it('returns copies with the "with" methods', function () {
    $original = new ModelOptions('llama-3.3-70b');

    $copy = $original->withModel('gpt-4o')->withTemperature(0.8)->withMaxTokens(50);

    expect($copy->model)->toBe('gpt-4o')
        ->and($copy->temperature)->toBe(0.8)
        ->and($copy->maxTokens)->toBe(50)
        ->and($original->model)->toBe('llama-3.3-70b');
});

it('builds options from an array and back', function () {
    $data = [
        'model' => 'llama-3.3-70b',
        'temperature' => 0.5,
        'maxTokens' => 300,
        'topP' => 0.8,
        'stop' => ['END'],
        'seed' => 7,
    ];

    expect(ModelOptions::fromArray($data)->toArray())->toBe($data);
});
