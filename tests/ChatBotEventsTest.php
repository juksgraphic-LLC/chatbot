<?php

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Events\ChatEvent;
use Juksgraphic\ChatBot\Events\Event;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Http\RetryingHttpClient;
use Juksgraphic\ChatBot\Rag\InMemoryIndexCache;
use Juksgraphic\ChatBot\Tests\Support\ArrayLogger;

/**
 * Record the events of a bot.
 *
 * @param  ChatBot  $bot  Bot to watch.
 * @return ArrayObject<int, ChatEvent>
 */
function recordEvents(ChatBot $bot): ArrayObject
{
    $events = new ArrayObject;
    $bot->events()->onAll(fn (ChatEvent $event) => $events->append($event));

    return $events;
}

/**
 * Event names, in order.
 *
 * @param  ArrayObject<int, ChatEvent>  $events  Recorded events.
 * @return list<string>
 */
function eventNames(ArrayObject $events): array
{
    return array_map(fn (ChatEvent $event) => $event->event->value, $events->getArrayCopy());
}

it('sends asking then answered events', function () {
    $bot = new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient([FakeHttpClient::response(apiReply('Hi'))]));
    $events = recordEvents($bot);

    $answer = $bot->ask('  Hello ');

    expect(eventNames($events))->toBe(['asking', 'answered'])
        ->and($events[1]->answer)->toBe($answer)
        ->and($events[1]->question)->toBe('Hello')
        ->and($events[1]->conversationId)->toBe($bot->conversationId())
        ->and($events[1]->durationMs)->toBeGreaterThan(0);
});

it('sends searched with documents and refused for guards', function () {
    $bot = (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient, [__DIR__.'/Fixtures/docs']))->strict();
    $events = recordEvents($bot);

    $bot->ask('Vous vendez des sacs à main ?');

    expect(eventNames($events))->toBe(['asking', 'searched', 'refused', 'answered'])
        ->and($events[1]->sources)->toBe([])
        ->and($events[2]->guard->reason)->toBe('no_source');
});

it('sends refused without guard when the model refuses', function () {
    $bot = (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient([FakeHttpClient::response(apiReply('No way.'))])))->refusalMessage('No way.');
    $events = recordEvents($bot);

    $bot->ask('Q');

    expect(eventNames($events))->toBe(['asking', 'refused', 'answered'])
        ->and($events[1]->guard)->toBeNull()
        ->and($events[1]->answer->refusalReason)->toBe('model');
});

it('sends failed, then throws the same error', function () {
    $bot = new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient([FakeHttpClient::response(['message' => 'down'], 500)]));
    $events = recordEvents($bot);

    expect(fn () => $bot->ask('Q'))->toThrow(ApiException::class)
        ->and(eventNames($events))->toBe(['asking', 'failed'])
        ->and($events[1]->error)->toBeInstanceOf(ApiException::class)
        ->and($bot->questions())->toBe([]);
});

it('listens to one event with on()', function () {
    $tokens = new ArrayObject;
    $bot = (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient([FakeHttpClient::response(apiReply())])))
        ->on(Event::Answered, fn (ChatEvent $event) => $tokens->append($event->answer->usage->totalTokens));

    $bot->ask('Q');

    expect($tokens->getArrayCopy())->toBe([13]);
});

it('writes to a PSR-3 logger', function () {
    $logger = new ArrayLogger;
    $bot = (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient([FakeHttpClient::response(apiReply())])))->logger($logger);

    $bot->ask('Q');

    expect($logger->lines())->toBe(['debug: ChatBot: question received', 'info: ChatBot: answer sent']);
});

it('sends no event for an empty question', function () {
    $bot = new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient);
    $events = recordEvents($bot);

    expect(fn () => $bot->ask(' '))->toThrow(ConfigurationException::class)
        ->and(eventNames($events))->toBe([]);
});

it('caches the index through indexCache()', function () {
    $cache = new InMemoryIndexCache;
    $make = fn () => (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient, [__DIR__.'/Fixtures/docs']))->indexCache($cache);

    $make()->search('livraison');
    $sources = $make()->search('livraison');

    expect($cache->hits)->toBe(1)
        ->and($sources[0]->file)->toBe('faq.md');
});

it('answers after a temporary API error with a retrying client', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(['message' => 'busy'], 503), FakeHttpClient::response(apiReply('Back!'))]);
    $bot = new ChatBot('m', BaseUrl::Cerebras, new RetryingHttpClient($client, sleep: fn () => null));

    expect($bot->ask('Q')->content)->toBe('Back!')
        ->and($client->requests())->toHaveCount(2);
});
