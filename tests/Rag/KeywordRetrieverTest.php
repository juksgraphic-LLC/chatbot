<?php

use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\KeywordRetriever;
use Juksgraphic\ChatBot\Rag\Source;

/** A retriever indexed with shop chunks. */
function shopRetriever(): KeywordRetriever
{
    $retriever = new KeywordRetriever;
    $retriever->index([
        new Chunk('faq.md', 0, 'La livraison standard prend 3 à 5 jours. La livraison express prend 24 heures.'),
        new Chunk('faq.md', 1, 'Nous acceptons la carte bancaire et PayPal.'),
        new Chunk('retours.md', 0, 'Vous avez 30 jours pour retourner un article.'),
        new Chunk('produits.json', 0, 'nom: Basket Runner X, prix: 89 €, chaussures de running'),
    ]);

    return $retriever;
}

/** Files of the found sources. */
function foundIds(array $sources): array
{
    return array_map(fn (Source $source) => "{$source->file}#{$source->chunkIndex}", $sources);
}

it('finds the most relevant chunk first', function () {
    expect(foundIds(shopRetriever()->retrieve('Combien de temps pour la livraison ?', 4)))->toBe(['faq.md#0'])
        ->and(foundIds(shopRetriever()->retrieve('Je peux payer avec PayPal ?', 4)))->toBe(['faq.md#1']);
});

it('matches without accents and plurals', function () {
    expect(foundIds(shopRetriever()->retrieve('LIVRAISONS', 4)))->toBe(['faq.md#0'])
        ->and(foundIds(shopRetriever()->retrieve('chaussure', 4)))->toBe(['produits.json#0']);
});

it('ranks chunks with more matching words higher', function () {
    $sources = shopRetriever()->retrieve('jours livraison', 4);

    expect(foundIds($sources))->toBe(['faq.md#0', 'retours.md#0'])
        ->and($sources[0]->score)->toBeGreaterThan($sources[1]->score);
});

it('gives rare words more weight', function () {
    $retriever = new KeywordRetriever;
    $retriever->index([
        new Chunk('a', 0, 'shoes shoes shoes'),
        new Chunk('b', 0, 'shoes boots'),
        new Chunk('c', 0, 'shoes'),
    ]);

    expect(foundIds($retriever->retrieve('boots shoes', 3))[0])->toBe('b#0');
});

it('respects the limit', function () {
    expect(shopRetriever()->retrieve('jours livraison', 1))->toHaveCount(1)
        ->and(shopRetriever()->retrieve('jours', 0))->toBe([]);
});

it('returns nothing without matching words', function () {
    expect(shopRetriever()->retrieve('recette de gâteau au chocolat', 4))->toBe([])
        ->and(shopRetriever()->retrieve('le la les', 4))->toBe([])
        ->and((new KeywordRetriever)->retrieve('livraison', 4))->toBe([]);
});

it('replaces the old index', function () {
    $retriever = shopRetriever();
    $retriever->index([new Chunk('new.md', 0, 'Only cats here.')]);

    expect($retriever->retrieve('livraison', 4))->toBe([])
        ->and(foundIds($retriever->retrieve('cats', 4)))->toBe(['new.md#0']);
});
