<?php

use Juksgraphic\ChatBot\Contracts\EmbedderInterface;
use Juksgraphic\ChatBot\Embeddings\EmbeddingRetriever;
use Juksgraphic\ChatBot\Embeddings\InMemoryVectorStore;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Tests\Support\FakeEmbedder;

/** Three shop chunks. */
function shopChunks(): array
{
    return [
        new Chunk('faq.md', 0, 'La livraison prend 3 jours.'),
        new Chunk('retours.md', 0, 'Le retour est gratuit, remboursement sous 10 jours.'),
        new Chunk('produits.json', 0, 'Basket Runner X, prix 89 €.'),
    ];
}

it('finds a chunk by meaning, not by word', function () {
    $retriever = new EmbeddingRetriever(new FakeEmbedder);
    $retriever->index(shopChunks());

    $sources = $retriever->retrieve('Quand vais-je recevoir mon colis ?', 4);

    expect($sources)->toHaveCount(1)
        ->and($sources[0]->file)->toBe('faq.md')
        ->and($sources[0]->score)->toEqualWithDelta(1.0, 1e-9);
});

it('ranks by cosine and respects the limit', function () {
    $retriever = new EmbeddingRetriever(new FakeEmbedder, minScore: 0.0);
    $retriever->index(shopChunks());

    $files = array_map(fn ($source) => $source->file, $retriever->retrieve('Combien coûtent vos baskets ?', 2));

    expect($files)->toBe(['produits.json', 'faq.md']);
});

it('drops chunks below the minimum score', function () {
    $retriever = new EmbeddingRetriever(new FakeEmbedder);
    $retriever->index(shopChunks());

    expect($retriever->retrieve('Vous vendez des sacs à main ?', 4))->toBe([]);
});

it('embeds each chunk once, then uses the store', function () {
    $store = new InMemoryVectorStore;
    $embedder = new FakeEmbedder;

    (new EmbeddingRetriever($embedder, $store))->index(shopChunks());
    expect($embedder->textsSent())->toBe(3)
        ->and($store->count())->toBe(3);

    // Next request: same store, nothing to embed
    (new EmbeddingRetriever($embedder, $store))->index(shopChunks());
    expect($embedder->textsSent())->toBe(3);
});

it('embeds only new or changed chunks', function () {
    $store = new InMemoryVectorStore;
    $embedder = new FakeEmbedder;
    (new EmbeddingRetriever($embedder, $store))->index(shopChunks());

    $chunks = shopChunks();
    $chunks[0] = new Chunk('faq.md', 0, 'La livraison prend 2 jours.');
    (new EmbeddingRetriever($embedder, $store))->index($chunks);

    expect($embedder->calls[1])->toBe(['La livraison prend 2 jours.']);
});

it('embeds the same text once', function () {
    $embedder = new FakeEmbedder;

    (new EmbeddingRetriever($embedder))->index([new Chunk('a.md', 0, 'Même texte'), new Chunk('b.md', 0, 'Même texte')]);

    expect($embedder->calls)->toBe([['Même texte']]);
});

it('uses new vectors for another model', function () {
    $store = new InMemoryVectorStore;
    (new EmbeddingRetriever(new FakeEmbedder('model-a'), $store))->index(shopChunks());

    $other = new FakeEmbedder('model-b');
    (new EmbeddingRetriever($other, $store))->index(shopChunks());

    expect($other->textsSent())->toBe(3)
        ->and($store->count())->toBe(6);
});

it('calls no API without chunks', function () {
    $embedder = new FakeEmbedder;
    $retriever = new EmbeddingRetriever($embedder);
    $retriever->index([]);

    expect($retriever->retrieve('colis ?', 4))->toBe([])
        ->and($embedder->calls)->toBe([]);
});

it('refuses an embedder that returns a wrong count', function () {
    $broken = new class implements EmbedderInterface
    {
        public function embed(array $texts): array
        {
            return [[1.0]];
        }

        public function name(): string
        {
            return 'broken';
        }
    };

    (new EmbeddingRetriever($broken))->index(shopChunks());
})->throws(ApiException::class, 'expected 3 embeddings, got 1');

it('refuses a minimum score out of range', function () {
    new EmbeddingRetriever(new FakeEmbedder, minScore: 1.5);
})->throws(ConfigurationException::class);
