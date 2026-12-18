<?php

use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

it('can be caught as a ChatBotException', function () {
    expect(ConfigurationException::emptyValue('name'))->toBeInstanceOf(ChatBotException::class);
});

it('builds clear messages', function () {
    expect(ConfigurationException::emptyValue('name')->getMessage())
        ->toBe('The value of "name" cannot be empty.')
        ->and(ConfigurationException::outOfRange('temperature', 3, 0, 2)->getMessage())
        ->toBe('The value of "temperature" must be between 0 and 2, 3 given.')
        ->and(ConfigurationException::invalidUrl('abc')->getMessage())
        ->toBe('The base URL "abc" is not a valid http(s) URL.')
        ->and(ConfigurationException::tooMany('stop', 4)->getMessage())
        ->toBe('The field "stop" accepts at most 4 items.');
});
