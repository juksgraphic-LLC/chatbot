<?php

use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

it('has no limits by default', function () {
    $scope = new Scope;

    expect($scope->allowedTopics)->toBe([])
        ->and($scope->forbiddenTopics)->toBe([])
        ->and($scope->refusalMessage)->toBe(Scope::DEFAULT_REFUSAL)
        ->and($scope->strict)->toBeFalse()
        ->and($scope->hasLimits())->toBeFalse();
});

it('cleans topics', function () {
    $scope = new Scope(allowedTopics: [' delivery ', '', 'orders', 'delivery']);

    expect($scope->allowedTopics)->toBe(['delivery', 'orders']);
});

it('has limits when topics or strict mode are set', function () {
    expect((new Scope(allowedTopics: ['orders']))->hasLimits())->toBeTrue()
        ->and((new Scope(forbiddenTopics: ['politics']))->hasLimits())->toBeTrue()
        ->and((new Scope(strict: true))->hasLimits())->toBeTrue();
});

it('refuses an empty refusal message', function () {
    new Scope(refusalMessage: ' ');
})->throws(ConfigurationException::class, '"refusalMessage" cannot be empty');

it('returns copies with the "with" methods', function () {
    $original = new Scope;

    $copy = $original
        ->withAllowedTopics(['orders'])
        ->withForbiddenTopics(['politics'])
        ->withRefusalMessage('No.')
        ->withStrict(true);

    expect($copy->toArray())->toBe([
        'allowedTopics' => ['orders'],
        'forbiddenTopics' => ['politics'],
        'refusalMessage' => 'No.',
        'strict' => true,
    ])->and($original->hasLimits())->toBeFalse();
});

it('builds a scope from an array and back', function () {
    $data = [
        'allowedTopics' => ['orders'],
        'forbiddenTopics' => ['politics'],
        'refusalMessage' => 'No.',
        'strict' => true,
    ];

    expect(Scope::fromArray($data)->toArray())->toBe($data);
});
