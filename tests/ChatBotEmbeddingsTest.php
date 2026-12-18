<?php

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Embeddings\EmbeddingRetriever;
use Juksgraphic\ChatBot\Embeddings\InMemoryVectorStore;
use Juksgraphic\ChatBot\Guard\GuardResult;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Rag\HybridRetriever;
use Juksgraphic\ChatBot\Rag\KeywordRetriever;
use Juksgraphic\ChatBot\Tests\Support\FakeEmbedder;

/** A strict shop bot with the test documents. */
function strictDocsBot(FakeHttpClient $client): ChatBot
{
    return (new ChatBot('m', BaseUrl::Cerebras, $client, [__DIR__.'/Fixtures/docs']))
        ->refusalMessage('Désolé.')
        ->strict();
}

it('searches with keywords by default', function () {
    expect(strictDocsBot(new FakeHttpClient)->knowledgeBase()->retriever())->toBeInstanceOf(KeywordRetriever::class);
});

it('refuses a synonym question with keywords only', function () {
    $client = new FakeHttpClient;

    expect(strictDocsBot($client)->ask('Quand vais-je recevoir mon colis ?')->refusalReason)->toBe(GuardResult::NO_SOURCE)
        ->and($client->requests())->toBe([]);
});

it('answers the same question with embeddings', function () {
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply('Sous 3 à 5 jours.'))]);
    $bot = strictDocsBot($client)->embeddings(new FakeEmbedder);

    $answer = $bot->ask('Quand vais-je recevoir mon colis ?');

    expect($answer->isRefused())->toBeFalse()
        ->and($answer->sources[0]->file)->toBe('faq.md')
        ->and($bot->systemPrompt('Quand vais-je recevoir mon colis ?'))->toContain('La livraison standard prend 3 à 5 jours');
});

it('uses hybrid search by default, or embeddings only', function () {
    $bot = strictDocsBot(new FakeHttpClient);

    expect($bot->embeddings(new FakeEmbedder)->knowledgeBase()->retriever())->toBeInstanceOf(HybridRetriever::class)
        ->and($bot->embeddings(new FakeEmbedder, hybrid: false)->knowledgeBase()->retriever())->toBeInstanceOf(EmbeddingRetriever::class);
});

it('still refuses what no document talks about', function () {
    $client = new FakeHttpClient;

    expect(strictDocsBot($client)->embeddings(new FakeEmbedder)->ask('Vous vendez des sacs à main ?')->refusalReason)->toBe(GuardResult::NO_SOURCE)
        ->and($client->requests())->toBe([]);
});

it('embeds the documents once for many questions', function () {
    $embedder = new FakeEmbedder;
    $store = new InMemoryVectorStore;
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply('A')), FakeHttpClient::response(apiReply('B'))]);
    $bot = strictDocsBot($client)->embeddings($embedder, $store);

    $bot->ask('Quand vais-je recevoir mon colis ?');
    $chunkCalls = count($embedder->calls[0]);
    $bot->ask('Comment se faire rembourser ?');

    // First call: chunks; then one call per question
    expect($embedder->calls)->toHaveCount(3)
        ->and($store->count())->toBe($chunkCalls)
        ->and($embedder->calls[2])->toBe(['Comment se faire rembourser ?']);
});

it('sets a retriever without documents yet', function () {
    $bot = (new ChatBot('m', BaseUrl::Cerebras, new FakeHttpClient))->useRetriever(new EmbeddingRetriever(new FakeEmbedder));
    $bot->addText('Le colis arrive en 3 jours.', 'livraison');

    expect($bot->search('Quand arrive la livraison ?')[0]->file)->toBe('livraison');
});
