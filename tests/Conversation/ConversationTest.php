<?php

use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Conversation\Conversation;
use Juksgraphic\ChatBot\Conversation\Message;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/** A conversation with three answers. */
function threeAnswers(): Conversation
{
    return new Conversation('chat-1', [
        new Answer('Q1', 'A1'),
        new Answer('Q2', 'A2'),
        new Answer('Q3', 'A3'),
    ]);
}

it('starts empty with a random id', function () {
    $first = new Conversation;
    $second = new Conversation;

    expect($first->isEmpty())->toBeTrue()
        ->and($first->count())->toBe(0)
        ->and($first->last())->toBeNull()
        ->and($first->id)->toHaveLength(32)
        ->and($first->id)->not->toBe($second->id);
});

it('refuses an empty id', function () {
    new Conversation(' ');
})->throws(ConfigurationException::class, '"id" cannot be empty');

it('refuses unsafe ids', function (string $id) {
    expect(fn () => new Conversation($id))->toThrow(ConfigurationException::class, '"id" is invalid');
})->with([
    'space' => ['a b'],
    'quote' => ["a'b"],
    'slash' => ['../x'],
    'too long' => [str_repeat('a', 65)],
]);

it('accepts safe ids', function () {
    expect((new Conversation('user-42_chat'))->id)->toBe('user-42_chat');
});

it('uses the first question as title', function () {
    $long = new Conversation(null, [new Answer(str_repeat('word ', 30), 'A')]);

    expect(threeAnswers()->title())->toBe('Q1')
        ->and((new Conversation)->title())->toBe('')
        ->and(mb_strlen($long->title(20)))->toBe(20)
        ->and($long->title(20))->toEndWith('…');
});

it('keeps answers and questions in order', function () {
    $conversation = threeAnswers();

    expect($conversation->questions())->toBe(['Q1', 'Q2', 'Q3'])
        ->and($conversation->count())->toBe(3)
        ->and($conversation->last()->content)->toBe('A3');
});

it('turns answers into messages', function () {
    $messages = array_map(fn (Message $message) => $message->toArray(), threeAnswers()->messages());

    expect($messages)->toBe([
        ['role' => 'user', 'content' => 'Q1'],
        ['role' => 'assistant', 'content' => 'A1'],
        ['role' => 'user', 'content' => 'Q2'],
        ['role' => 'assistant', 'content' => 'A2'],
        ['role' => 'user', 'content' => 'Q3'],
        ['role' => 'assistant', 'content' => 'A3'],
    ]);
});

it('keeps only the latest answers with a limit', function (int $limit, int $count, ?string $first) {
    $messages = threeAnswers()->messages($limit);

    expect($messages)->toHaveCount($count)
        ->and($messages[0]->content ?? null)->toBe($first);
})->with([
    'no memory' => [0, 0, null],
    'last one' => [1, 2, 'Q3'],
    'last two' => [2, 4, 'Q2'],
    'more than stored' => [10, 6, 'Q1'],
]);

it('refuses a negative limit', function () {
    threeAnswers()->messages(-1);
})->throws(ConfigurationException::class);

it('clears answers but keeps the id', function () {
    $conversation = threeAnswers()->clear();

    expect($conversation->isEmpty())->toBeTrue()
        ->and($conversation->id)->toBe('chat-1');
});

it('rebuilds the same conversation from its array', function () {
    $data = threeAnswers()->toArray();

    expect($data['id'])->toBe('chat-1')
        ->and($data['answers'])->toHaveCount(3)
        ->and(Conversation::fromArray($data)->toArray())->toBe($data);
});

it('refuses invalid arrays', function (array $data) {
    expect(fn () => Conversation::fromArray($data))->toThrow(ConfigurationException::class);
})->with([
    'answers not a list' => [['answers' => 'nope']],
    'answer not an array' => [['answers' => ['nope']]],
    'bad answer' => [['answers' => [['question' => 'Q']]]],
]);

it('does not send refused answers to the model', function () {
    $conversation = new Conversation(null, [
        new Answer('Q1', 'A1'),
        Answer::refusal('Forbidden question', 'No.', 'forbidden_topic'),
        new Answer('Q3', 'A3'),
    ]);

    $contents = array_map(fn (Message $message) => $message->content, $conversation->messages());

    expect($contents)->toBe(['Q1', 'A1', 'Q3', 'A3'])
        ->and($conversation->questions())->toBe(['Q1', 'Forbidden question', 'Q3'])
        ->and(array_map(fn (Message $message) => $message->content, $conversation->messages(1)))->toBe(['Q3', 'A3']);
});
