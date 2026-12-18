<?php

use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Events\ChatEvent;
use Juksgraphic\ChatBot\Events\Event;
use Juksgraphic\ChatBot\Events\EventDispatcher;
use Juksgraphic\ChatBot\Events\LogListener;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Guard\GuardResult;
use Juksgraphic\ChatBot\Providers\Usage;
use Juksgraphic\ChatBot\Rag\Source;
use Juksgraphic\ChatBot\Tests\Support\ArrayLogger;

// ---------- EventDispatcher ----------

it('calls listeners of the event, in order', function () {
    $calls = new ArrayObject;
    $events = (new EventDispatcher)
        ->on(Event::Answered, fn (ChatEvent $event) => $calls->append("first {$event->question}"))
        ->on(Event::Answered, fn (ChatEvent $event) => $calls->append('second'))
        ->on(Event::Failed, fn () => $calls->append('never'));

    $events->emit(new ChatEvent(Event::Answered, 'Q', 'c1'));

    expect($calls->getArrayCopy())->toBe(['first Q', 'second'])
        ->and($events->count(Event::Answered))->toBe(2);
});

it('listens to every event at once and clears', function () {
    $events = (new EventDispatcher)->onAll(fn () => null);

    expect(array_map($events->count(...), Event::cases()))->toBe([1, 1, 1, 1, 1])
        ->and($events->clear(Event::Asking)->count(Event::Asking))->toBe(0)
        ->and($events->clear()->count(Event::Failed))->toBe(0);
});

// ---------- LogListener ----------

it('logs each event at the right level, without texts', function () {
    $logger = new ArrayLogger;
    $log = new LogListener($logger);
    $answer = new Answer('Secret question', 'Secret answer', 'm', new Usage(10, 5, 15));

    $log(new ChatEvent(Event::Asking, 'Secret question', 'c1'));
    $log(new ChatEvent(Event::Searched, 'Secret question', 'c1', 2.5, [new Source('faq.md', 0, 't', 3.123456)]));
    $log(new ChatEvent(Event::Answered, 'Secret question', 'c1', 812.34, answer: $answer));
    $log(new ChatEvent(Event::Failed, 'Secret question', 'c1', error: ApiException::fromStatus(500, 'down')));

    expect($logger->lines())->toBe([
        'debug: ChatBot: question received',
        'debug: ChatBot: documents searched',
        'info: ChatBot: answer sent',
        'error: ChatBot: question failed',
    ])
        ->and($logger->logs[1]['context'])->toMatchArray(['sources' => 1, 'files' => ['faq.md'], 'best_score' => 3.1235])
        ->and($logger->logs[2]['context'])->toMatchArray(['conversation' => 'c1', 'duration_ms' => 812.3, 'total_tokens' => 15, 'question_length' => 15])
        ->and($logger->logs[3]['context'])->toMatchArray(['error' => ApiException::class, 'status' => 500])
        ->and(json_encode($logger->logs))->not->toContain('Secret');
});

it('logs refusals once, as a notice', function () {
    $logger = new ArrayLogger;
    $log = new LogListener($logger);
    $refusal = Answer::refusal('Q', 'No.', 'forbidden_topic');

    $log(new ChatEvent(Event::Refused, 'Q', 'c1', answer: $refusal, guard: GuardResult::refuse('forbidden_topic', 'Topic "x".')));
    $log(new ChatEvent(Event::Answered, 'Q', 'c1', answer: $refusal));

    expect($logger->lines())->toBe(['notice: ChatBot: question refused'])
        ->and($logger->logs[0]['context'])->toMatchArray(['reason' => 'forbidden_topic', 'detail' => 'Topic "x".']);
});

it('warns about truncated answers', function () {
    $logger = new ArrayLogger;

    (new LogListener($logger))(new ChatEvent(Event::Answered, 'Q', 'c1', answer: new Answer('Q', 'Cut...', 'm', truncated: true)));

    expect($logger->lines())->toBe(['warning: ChatBot: answer truncated, raise maxTokens']);
});

it('logs texts only when asked', function () {
    $logger = new ArrayLogger;

    (new LogListener($logger, logContent: true))(new ChatEvent(Event::Answered, 'My question', 'c1', answer: new Answer('My question', 'My answer')));

    expect($logger->logs[0]['context'])->toMatchArray(['question' => 'My question', 'answer' => 'My answer']);
});
