<?php

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Rag\KnowledgeBase;
use Juksgraphic\ChatBot\Rag\Source;
use Juksgraphic\ChatBot\Storage\PdoStore;

/** A chatbot with the test documents. */
function docsBot(FakeHttpClient $client, array $files = []): ChatBot
{
    $client->push(FakeHttpClient::response(apiReply('Answer from docs')));

    return new ChatBot('m', BaseUrl::Cerebras, $client, $files ?: [__DIR__.'/Fixtures/docs']);
}

it('sends the found extracts in the system prompt', function () {
    $client = new FakeHttpClient;

    docsBot($client)->ask('Livrez-vous en Suisse ?');

    $system = $client->lastRequest()['body']['messages'][0]['content'];

    expect($system)->toContain('# Context')
        ->toContain('] faq.md')
        ->toContain('Nous livrons aussi en Belgique et en Suisse sous 7 jours.');
});

it('returns the sources with the answer', function () {
    $answer = docsBot(new FakeHttpClient)->ask('Quels sont les horaires du service client ?');

    expect($answer->sources[0])->toBeInstanceOf(Source::class)
        ->and($answer->sources[0]->file)->toBe('horaires.txt')
        ->and($answer->toArray()['sources'][0])->toMatchArray(['file' => 'horaires.txt', 'chunk' => 0])
        ->and($answer->toArray()['sources'][0]['excerpt'])->toContain('du lundi au vendredi');
});

it('tells the model when nothing matches', function () {
    $client = new FakeHttpClient;

    $answer = docsBot($client)->ask('Une recette de gâteau ?');

    expect($answer->sources)->toBe([])
        ->and($client->lastRequest()['body']['messages'][0]['content'])->toContain('No document matches this question.');
});

it('sends no context section without documents', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply())]);

    (new ChatBot('m', BaseUrl::Cerebras, $client))->ask('Hi');

    expect($client->lastRequest()['body']['messages'][0]['content'])->not->toContain('# Context');
});

it('limits the number of extracts', function () {
    $bot = docsBot(new FakeHttpClient)->topK(1);

    expect($bot->search('livraison jours retour'))->toHaveCount(1)
        ->and(docsBot(new FakeHttpClient)->search('livraison jours retour'))->toHaveCount(2);
});

it('adds files and text after construction', function () {
    $bot = new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient);

    $bot->addFile(__DIR__.'/Fixtures/docs/horaires.txt')->addText('Le magasin de Lyon ferme à 19 h.', 'lyon');

    expect(array_keys($bot->files()))->toBe(['horaires.txt'])
        ->and($bot->search('Lyon')[0]->file)->toBe('lyon');
});

it('accepts a custom knowledge base or none', function () {
    $bot = docsBot(new FakeHttpClient)->knowledge((new KnowledgeBase)->addText('Only cats.', 'cats'));

    expect($bot->search('cats')[0]->file)->toBe('cats')
        ->and($bot->knowledge(null)->search('cats'))->toBe([])
        ->and($bot->knowledgeBase())->toBeNull();
});

it('shows the prompt with context for a question', function () {
    $bot = docsBot(new FakeHttpClient);

    expect($bot->systemPrompt())->not->toContain('# Context')
        ->and($bot->systemPrompt('Livrez-vous en Suisse ?'))->toContain('Suisse sous 7 jours');
});

it('keeps sources after saving and loading', function () {
    $store = (new PdoStore(sqlite()))->createTables();
    $bot = docsBot(new FakeHttpClient)->store($store);

    $bot->ask('Comment retourner un article ?');
    $loaded = $store->load($bot->conversationId())->last();

    expect($loaded->sources[0]->file)->toBe('sub/retours.md')
        ->and($loaded->toArray()['sources'])->toBe($bot->lastAnswer()->toArray()['sources']);
});

it('fails early for a missing file', function () {
    new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient, ['/no/such/file.md']);
})->throws(DocumentLoadException::class, 'does not exist');

it('refuses an invalid topK', function () {
    docsBot(new FakeHttpClient)->topK(0);
})->throws(ConfigurationException::class, '"topK" must be between 1 and 20');
