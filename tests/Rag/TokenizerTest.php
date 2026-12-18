<?php

use Juksgraphic\ChatBot\Rag\Tokenizer;

it('lowercases, removes accents and punctuation', function () {
    expect((new Tokenizer)->tokenize('Délai, LIVRAISON & Prix!'))->toBe(['delai', 'livraison', 'prix']);
});

it('removes French and English stop words', function () {
    expect((new Tokenizer)->tokenize('Quels sont les délais de la livraison ?'))->toBe(['delai', 'livraison'])
        ->and((new Tokenizer)->tokenize('What is the delivery time for my order?'))->toBe(['delivery', 'time', 'order']);
});

it('removes simple plurals', function (string $word, string $expected) {
    expect((new Tokenizer)->tokenize($word))->toBe([$expected]);
})->with([
    ['chaussures', 'chaussure'],
    ['shoes', 'shoe'],
    ['chevaux', 'cheval'],
    ['prix', 'prix'],
    ['bus', 'bus'],
    ['cas', 'cas'],
]);

it('keeps numbers and drops one letter words', function () {
    expect((new Tokenizer)->tokenize('Taille 43 x 2'))->toBe(['taille', '43']);
});

it('returns nothing for empty text', function () {
    expect((new Tokenizer)->tokenize(' ?! '))->toBe([]);
});
