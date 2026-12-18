<?php

use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Loaders\JsonLoader;

/** Write a temporary JSON file. */
function tempJson(string $json): string
{
    $path = tempnam(sys_get_temp_dir(), 'json').'.json';
    file_put_contents($path, $json);

    return $path;
}

it('supports only json files', function () {
    expect((new JsonLoader)->supports('a.json'))->toBeTrue()
        ->and((new JsonLoader)->supports('a.JSON'))->toBeTrue()
        ->and((new JsonLoader)->supports('a.txt'))->toBeFalse();
});

it('turns a list into one paragraph per item', function () {
    $document = (new JsonLoader)->load(__DIR__.'/../../Fixtures/docs/produits.json');

    expect($document->source)->toBe('produits.json')
        ->and($document->content)->toBe(<<<'TEXT'
            nom: Basket Runner X
            categorie: running
            prix: 89 €
            tailles: 38, 39, 40, 41, 42, 43, 44

            nom: Mocassin Classique
            categorie: ville
            prix: 120 €
            tailles: 40, 41, 42

            nom: Botte Montagne
            categorie: randonnee
            prix: 149 €
            impermeable: yes
            TEXT);
});

it('flattens nested objects with dotted keys', function () {
    $path = tempJson('{"shop": {"name": "Juks", "open": false, "phone": null}, "city": "Paris"}');

    expect((new JsonLoader)->load($path)->content)->toBe("shop.name: Juks\nshop.open: no\ncity: Paris");
});

it('reads a single value', function () {
    expect((new JsonLoader)->load(tempJson('"Just text"'))->content)->toBe('Just text');
});

it('throws for invalid JSON', function () {
    (new JsonLoader)->load(tempJson('{"broken": '));
})->throws(DocumentLoadException::class, 'is not valid JSON');
