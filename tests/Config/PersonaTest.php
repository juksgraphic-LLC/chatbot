<?php

use Juksgraphic\ChatBot\Config\Persona;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

it('creates a persona with default values', function () {
    $persona = new Persona('Juks');

    expect($persona->name)->toBe('Juks')
        ->and($persona->behavior)->toBe('')
        ->and($persona->language)->toBeNull();
});

it('refuses an empty name', function () {
    new Persona('   ');
})->throws(ConfigurationException::class, '"name" cannot be empty');

it('returns copies with the "with" methods', function () {
    $original = new Persona('Juks');

    $copy = $original
        ->withName('Max')
        ->withBehavior('Be polite.')
        ->withLanguage('fr');

    expect($copy->toArray())->toBe([
        'name' => 'Max',
        'behavior' => 'Be polite.',
        'language' => 'fr',
    ])->and($original->name)->toBe('Juks');
});

it('builds a persona from an array and back', function () {
    $data = ['name' => 'Juks', 'behavior' => 'Short answers.', 'language' => 'en'];

    expect(Persona::fromArray($data)->toArray())->toBe($data);
});

it('refuses an array without a name', function () {
    Persona::fromArray(['behavior' => 'Short answers.']);
})->throws(ConfigurationException::class);
