<?php

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Contracts\ProviderInterface;
use Juksgraphic\ChatBot\Events\ChatEvent;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Guard\GuardResult;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Providers\ChatResponse;
use Juksgraphic\ChatBot\Providers\Usage;
use Juksgraphic\ChatBot\Rag\Loaders\PdfLoader;
use Juksgraphic\ChatBot\Storage\InMemoryStore;

// ---------- askStream ----------

it('streams the answer and saves it like ask()', function () {
    $client = new FakeHttpClient([FakeHttpClient::sse(['Sous ', '3 jours.'])]);
    $store = new InMemoryStore;
    $bot = (new ChatBot('m', BaseUrl::Cerebras, $client))->store($store);
    $pieces = new ArrayObject;

    $answer = $bot->askStream('Délai ?', fn (string $text) => $pieces->append($text));

    expect($pieces->getArrayCopy())->toBe(['Sous ', '3 jours.'])
        ->and($answer->content)->toBe('Sous 3 jours.')
        ->and($answer->usage->totalTokens)->toBe(13)
        ->and($store->load($bot->conversationId())->last()->content)->toBe('Sous 3 jours.')
        ->and($client->lastRequest()['body']['stream'])->toBeTrue();
});

it('streams a guard refusal as one piece, without API call', function () {
    $client = new FakeHttpClient;
    $bot = (new ChatBot('m', BaseUrl::Cerebras, $client))->forbiddenTopics(['politique'])->refusalMessage('Non.');
    $pieces = new ArrayObject;

    $answer = $bot->askStream('Et la politique ?', fn (string $text) => $pieces->append($text));

    expect($pieces->getArrayCopy())->toBe(['Non.'])
        ->and($answer->refusalReason)->toBe(GuardResult::FORBIDDEN_TOPIC)
        ->and($client->requests())->toBe([]);
});

it('marks a streamed model refusal', function () {
    $bot = (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient([FakeHttpClient::sse(['Dé', 'solé.'])])))->refusalMessage('Désolé.');

    expect($bot->askStream('Q', fn () => null)->refusalReason)->toBe(GuardResult::MODEL);
});

it('sends the same events as ask()', function () {
    $bot = new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient([FakeHttpClient::sse(['Hi'])]));
    $names = new ArrayObject;
    $bot->events()->onAll(fn (ChatEvent $event) => $names->append($event->event->value));

    $bot->askStream('Q', fn () => null);

    expect($names->getArrayCopy())->toBe(['asking', 'answered']);
});

it('needs a provider that can stream', function () {
    $plain = new class implements ProviderInterface
    {
        public function chat(array $messages, ModelOptions $options): ChatResponse
        {
            return new ChatResponse('Hi', 'm', 'stop', new Usage(0, 0, 0));
        }
    };

    (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient))->useProvider($plain)->askStream('Q', fn () => null);
})->throws(ConfigurationException::class, 'StreamingProviderInterface');

// ---------- useClassifier ----------

it('refuses by meaning with the classifier, without the chat call', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply('REFUSED'))]);
    $bot = (new ChatBot('m', BaseUrl::Cerebras, $client, [__DIR__.'/Fixtures/docs']))
        ->allowedTopics(['chaussures', 'livraison'])
        ->useClassifier('small-model');

    $answer = $bot->ask('Pour qui voter aux élections ?');

    expect($answer->refusalReason)->toBe(GuardResult::OFF_TOPIC)
        ->and($client->requests())->toHaveCount(1)
        ->and($client->lastRequest()['body']['model'])->toBe('small-model');
});

it('classifies once, then answers', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply('ALLOWED')), FakeHttpClient::response(apiReply('3 à 5 jours.'))]);
    $bot = (new ChatBot('m', BaseUrl::Cerebras, $client, [__DIR__.'/Fixtures/docs']))
        ->allowedTopics(['livraison'])
        ->useClassifier();

    expect($bot->ask('Combien de jours pour la livraison ?')->content)->toBe('3 à 5 jours.')
        ->and($client->requests())->toHaveCount(2)
        ->and($client->requests()[0]['body']['model'])->toBe('m');
});

// ---------- addLoader ----------

it('reads PDF files after addLoader()', function () {
    $bot = (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient))
        ->addLoader(new PdfLoader)
        ->addFile(__DIR__.'/Fixtures/pdf/garantie.pdf');

    $sources = $bot->search('Quelle est la durée de la garantie ?');

    expect($bot->files())->toHaveKey('garantie.pdf')
        ->and($sources[0]->file)->toBe('garantie.pdf')
        ->and($sources[0]->text)->toContain('garantie de 2 ans');
});
