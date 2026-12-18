<?php

use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Conversation\Conversation;
use Juksgraphic\ChatBot\Conversation\MessageBuilder;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

it('sends only the question when there is no history', function () {
    expect((new MessageBuilder)->build('Hi', new Conversation))
        ->toBe([['role' => 'user', 'content' => 'Hi']]);
});

it('puts system prompt, history, then question', function () {
    $history = new Conversation(null, [new Answer('Q1', 'A1')]);

    expect((new MessageBuilder)->build('Q2', $history, 'Be short.'))->toBe([
        ['role' => 'system', 'content' => 'Be short.'],
        ['role' => 'user', 'content' => 'Q1'],
        ['role' => 'assistant', 'content' => 'A1'],
        ['role' => 'user', 'content' => 'Q2'],
    ]);
});

it('skips an empty system prompt', function () {
    expect((new MessageBuilder)->build('Hi', new Conversation, '  '))
        ->toBe([['role' => 'user', 'content' => 'Hi']]);
});

it('respects the history limit', function () {
    $history = new Conversation(null, [new Answer('Q1', 'A1'), new Answer('Q2', 'A2')]);

    expect((new MessageBuilder(1))->build('Q3', $history))->toBe([
        ['role' => 'user', 'content' => 'Q2'],
        ['role' => 'assistant', 'content' => 'A2'],
        ['role' => 'user', 'content' => 'Q3'],
    ])->and((new MessageBuilder(0))->build('Q3', $history))->toHaveCount(1);
});

it('refuses a negative history limit', function () {
    new MessageBuilder(-1);
})->throws(ConfigurationException::class, '"historyLimit" must be between 0');
