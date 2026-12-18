<?php

use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Conversation\Role;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Providers\ChatResponse;
use Juksgraphic\ChatBot\Providers\Usage;

it('builds an answer from a model reply', function () {
    $answer = Answer::fromResponse('Hi?', ChatResponse::fromApi(apiReply('Hello!')));

    expect($answer->question)->toBe('Hi?')
        ->and($answer->content)->toBe('Hello!')
        ->and($answer->model)->toBe('llama-3.3-70b')
        ->and($answer->usage->totalTokens)->toBe(13)
        ->and($answer->truncated)->toBeFalse();
});

it('marks an answer cut by maxTokens', function () {
    $data = apiReply('Hel');
    $data['choices'][0]['finish_reason'] = 'length';

    expect(Answer::fromResponse('Hi?', ChatResponse::fromApi($data))->truncated)->toBeTrue();
});

it('exports an array ready for JSON', function () {
    $answer = new Answer(
        question: 'Hi?',
        content: 'Hello!',
        model: 'm',
        usage: new Usage(1, 2, 3),
        createdAt: new DateTimeImmutable('2026-12-18T10:00:00+00:00'),
    );

    expect($answer->toArray())->toBe([
        'question' => 'Hi?',
        'answer' => 'Hello!',
        'refused' => false,
        'refusalReason' => null,
        'sources' => [],
        'model' => 'm',
        'usage' => ['promptTokens' => 1, 'completionTokens' => 2, 'totalTokens' => 3],
        'truncated' => false,
        'createdAt' => '2026-12-18T10:00:00+00:00',
    ]);
});

it('rebuilds the same answer from its array', function () {
    $answer = new Answer('Hi?', 'Hello!', 'm', new Usage(1, 2, 3), true);

    expect(Answer::fromArray($answer->toArray())->toArray())->toBe($answer->toArray());
});

it('accepts a minimal array', function () {
    $answer = Answer::fromArray(['question' => 'Q', 'answer' => 'A']);

    expect($answer->model)->toBe('')
        ->and($answer->usage->totalTokens)->toBe(0);
});

it('refuses invalid arrays', function (array $data, string $message) {
    expect(fn () => Answer::fromArray($data))->toThrow(ConfigurationException::class, $message);
})->with([
    'no answer' => [['question' => 'Q'], '"answer" is invalid'],
    'not a string' => [['question' => 'Q', 'answer' => 5], '"answer" is invalid'],
    'bad date' => [['question' => 'Q', 'answer' => 'A', 'createdAt' => 'not a date'], '"createdAt" is invalid'],
]);

it('turns into a user and an assistant message', function () {
    [$user, $assistant] = (new Answer('Q', 'A'))->toMessages();

    expect($user->role)->toBe(Role::User)
        ->and($user->content)->toBe('Q')
        ->and($assistant->role)->toBe(Role::Assistant)
        ->and($assistant->content)->toBe('A');
});

it('creates a refusal without model data', function () {
    $answer = Answer::refusal('Politics?', 'Sorry, off topic.', 'forbidden_topic');

    expect($answer->isRefused())->toBeTrue()
        ->and($answer->toArray())->toMatchArray([
            'question' => 'Politics?',
            'answer' => 'Sorry, off topic.',
            'refused' => true,
            'refusalReason' => 'forbidden_topic',
            'model' => '',
        ])
        ->and($answer->usage->totalTokens)->toBe(0);
});

it('marks a copy as refused', function () {
    $answer = new Answer('Q', 'No.', 'm', new Usage(1, 2, 3));
    $refused = $answer->asRefused('model');

    expect($refused->isRefused())->toBeTrue()
        ->and($refused->usage->totalTokens)->toBe(3)
        ->and($answer->isRefused())->toBeFalse();
});

it('keeps the refusal through its array', function () {
    $answer = Answer::refusal('Q', 'No.', 'no_source');

    expect(Answer::fromArray($answer->toArray())->refusalReason)->toBe('no_source');
});
