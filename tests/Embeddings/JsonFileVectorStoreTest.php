<?php

use Juksgraphic\ChatBot\Embeddings\JsonFileVectorStore;
use Juksgraphic\ChatBot\Exceptions\StorageException;

it('keeps vectors for the next request', function () {
    $path = tempVectorFile();
    (new JsonFileVectorStore($path))->save(['a' => [1.0, 2.0]]);

    expect((new JsonFileVectorStore($path))->find(['a']))->toBe(['a' => [1.0, 2.0]])
        ->and(json_decode((string) file_get_contents($path), true))->toMatchArray(['version' => 1]);
});

it('keeps vectors saved by another request', function () {
    $path = tempVectorFile();
    $first = new JsonFileVectorStore($path);
    $second = new JsonFileVectorStore($path);
    $first->count();
    $second->count();

    $first->save(['a' => [1.0]]);
    $second->save(['b' => [2.0]]);

    expect((new JsonFileVectorStore($path))->count())->toBe(2)
        ->and($second->find(['a']))->toBe(['a' => [1.0]]);
});

it('refuses a damaged file', function (string $content) {
    $path = tempVectorFile();
    file_put_contents($path, $content);

    (new JsonFileVectorStore($path))->count();
})->throws(StorageException::class, 'is invalid')->with([
    'not JSON' => ['{oops'],
    'no vectors key' => ['{"version":1}'],
    'number vector' => ['{"vectors":{"a":12}}'],
]);

it('refuses a damaged vector', function () {
    $path = tempVectorFile();
    file_put_contents($path, '{"vectors":{"a":"@@@"}}');

    (new JsonFileVectorStore($path))->find(['a']);
})->throws(StorageException::class, 'base64 vectors');

it('refuses a missing folder', function () {
    new JsonFileVectorStore('/no/such/folder/vectors.json');
})->throws(StorageException::class, 'Could not use the folder');
