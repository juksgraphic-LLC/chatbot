<?php

use Juksgraphic\ChatBot\Embeddings\PdoVectorStore;
use Juksgraphic\ChatBot\Exceptions\StorageException;

it('uses the prefix in the table name', function () {
    $pdo = sqlite();
    $store = (new PdoVectorStore($pdo, 'shop_'))->createTable()->createTable();
    $store->save(['a' => [1.0]]);

    expect($store->table)->toBe('shop_vectors')
        ->and((int) $pdo->query('SELECT COUNT(*) FROM shop_vectors')->fetchColumn())->toBe(1);
});

it('refuses a silent PDO or an unsafe prefix', function (Closure $build) {
    $build();
})->throws(StorageException::class)->with([
    'silent PDO' => [fn () => new PdoVectorStore(new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]))],
    'unsafe prefix' => [fn () => new PdoVectorStore(sqlite(), 'x; DROP')],
]);

it('writes SQL for each driver', function () {
    $store = new PdoVectorStore(sqlite());

    expect($store->createSql('mysql'))->toContain('MEDIUMTEXT')->toContain('ENGINE=InnoDB')
        ->and($store->createSql('pgsql'))->toContain('vector TEXT')
        ->and($store->saveSql('mysql'))->toStartWith('REPLACE INTO')
        ->and($store->saveSql('pgsql'))->toContain('ON CONFLICT (vector_key) DO UPDATE');
});

it('refuses an unknown driver', function () {
    (new PdoVectorStore(sqlite()))->createSql('oci');
})->throws(StorageException::class, 'not supported');

it('finds more keys than one query allows', function () {
    $store = (new PdoVectorStore(sqlite()))->createTable();
    $vectors = [];

    foreach (range(1, PdoVectorStore::KEYS_PER_QUERY + 20) as $number) {
        $vectors[hash('sha256', (string) $number)] = [(float) $number];
    }

    $store->save($vectors);

    expect($store->find(array_keys($vectors)))->toHaveCount(PdoVectorStore::KEYS_PER_QUERY + 20);
});

it('wraps SQL errors without the table', function () {
    (new PdoVectorStore(sqlite()))->count();
})->throws(StorageException::class, 'Could not count vectors');
