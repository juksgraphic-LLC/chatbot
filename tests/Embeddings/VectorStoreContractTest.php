<?php

use Juksgraphic\ChatBot\Contracts\VectorStoreInterface;
use Juksgraphic\ChatBot\Embeddings\InMemoryVectorStore;
use Juksgraphic\ChatBot\Embeddings\JsonFileVectorStore;
use Juksgraphic\ChatBot\Embeddings\PdoVectorStore;

// Every vector store must pass these tests
dataset('vectorStores', [
    'memory' => fn () => new InMemoryVectorStore,
    'json file' => fn () => new JsonFileVectorStore(tempVectorFile()),
    'sqlite' => fn () => (new PdoVectorStore(sqlite()))->createTable(),
]);

/** A new temp file path, deleted at shutdown. */
function tempVectorFile(): string
{
    $path = sys_get_temp_dir().'/chatbot-vectors-'.bin2hex(random_bytes(6)).'.json';
    register_shutdown_function(fn () => @unlink($path));

    return $path;
}

it('starts empty', function (VectorStoreInterface $store) {
    expect($store->count())->toBe(0)
        ->and($store->find(['a']))->toBe([]);
})->with('vectorStores');

it('saves and finds vectors by key', function (VectorStoreInterface $store) {
    $store->save(['a' => [0.5, -0.25], 'b' => [1.0, 2.0]]);

    expect($store->find(['a', 'missing']))->toBe(['a' => [0.5, -0.25]])
        ->and($store->find(['b', 'a']))->toEqualCanonicalizing(['a' => [0.5, -0.25], 'b' => [1.0, 2.0]])
        ->and($store->count())->toBe(2);
})->with('vectorStores');

it('replaces a vector with the same key', function (VectorStoreInterface $store) {
    $store->save(['a' => [1.0]]);
    $store->save(['a' => [2.0]]);

    expect($store->find(['a']))->toBe(['a' => [2.0]])
        ->and($store->count())->toBe(1);
})->with('vectorStores');

it('keeps about 7 digits', function (VectorStoreInterface $store) {
    $store->save(['a' => [0.123456789, -0.987654321]]);

    expect($store->find(['a'])['a'])->toEqualWithDelta([0.123456789, -0.987654321], 1e-6);
})->with('vectorStores');

it('clears every vector', function (VectorStoreInterface $store) {
    $store->save(['a' => [1.0], 'b' => [2.0]]);
    $store->clear();

    expect($store->count())->toBe(0)
        ->and($store->find(['a']))->toBe([]);
})->with('vectorStores');

it('ignores an empty save', function (VectorStoreInterface $store) {
    $store->save([]);

    expect($store->count())->toBe(0);
})->with('vectorStores');
