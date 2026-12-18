<?php

use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Conversation\Conversation;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use Juksgraphic\ChatBot\Storage\PdoSchema;
use Juksgraphic\ChatBot\Storage\PdoStore;

it('keeps each owner apart', function () {
    $pdo = sqlite();
    $alice = (new PdoStore($pdo, ownerId: 1))->createTables();
    $bob = new PdoStore($pdo, ownerId: 2);
    $guest = new PdoStore($pdo);

    $alice->save(new Conversation('alice-chat', [new Answer('Q', 'A')]));

    expect($bob->load('alice-chat'))->toBeNull()
        ->and($guest->load('alice-chat'))->toBeNull()
        ->and($bob->all())->toBe([])
        ->and($alice->all())->toHaveCount(1);
});

it('refuses to overwrite another owner conversation', function () {
    $pdo = sqlite();
    (new PdoStore($pdo, ownerId: 1))->createTables()->save(new Conversation('shared-id', [new Answer('Mine', 'A')]));

    expect(fn () => (new PdoStore($pdo, ownerId: 2))->save(new Conversation('shared-id', [new Answer('Hack', 'B')])))
        ->toThrow(StorageException::class, 'belongs to another owner')
        ->and((new PdoStore($pdo, ownerId: 1))->load('shared-id')->questions())->toBe(['Mine']);
});

it('does not delete another owner conversation', function () {
    $pdo = sqlite();
    $alice = (new PdoStore($pdo, ownerId: 'alice'))->createTables();
    $alice->save(new Conversation('chat', [new Answer('Q', 'A')]));

    (new PdoStore($pdo, ownerId: 'bob'))->delete('chat');

    expect($alice->load('chat'))->not->toBeNull();
});

it('treats int and string owner ids the same', function () {
    $pdo = sqlite();
    (new PdoStore($pdo, ownerId: 42))->createTables()->save(new Conversation('c', [new Answer('Q', 'A')]));

    expect((new PdoStore($pdo, ownerId: '42'))->load('c'))->not->toBeNull();
});

it('uses a custom table prefix', function () {
    $pdo = sqlite();
    (new PdoStore($pdo, prefix: 'shop_'))->createTables()->save(new Conversation('c'));

    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);

    expect($tables)->toBe(['shop_answers', 'shop_conversations']);
});

it('can create tables twice', function () {
    $store = new PdoStore(sqlite());

    $store->createTables();
    $store->createTables();

    expect($store->all())->toBe([]);
});

it('throws a StorageException when tables are missing', function () {
    (new PdoStore(sqlite()))->load('x');
})->throws(StorageException::class, 'Could not find conversation "x"');

it('rolls back a failed save', function () {
    $pdo = sqlite();
    $store = (new PdoStore($pdo))->createTables();
    $store->save(new Conversation('c', [new Answer('Old', 'A')]));

    // Break the answers table to make the save fail
    $pdo->exec('DROP TABLE chatbot_answers');

    expect(fn () => $store->save(new Conversation('c', [new Answer('New', 'B')])))->toThrow(StorageException::class)
        ->and($pdo->inTransaction())->toBeFalse()
        ->and($pdo->query('SELECT answers_count FROM chatbot_conversations')->fetchColumn())->toBe(1);
});

it('refuses a PDO connection in silent mode', function () {
    new PdoStore(new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]));
})->throws(StorageException::class, 'ERRMODE_EXCEPTION');

it('refuses an unsafe table prefix', function () {
    new PdoSchema(sqlite(), 'chat; DROP TABLE users; --');
})->throws(StorageException::class, 'may only contain letters');

it('writes MySQL friendly SQL', function () {
    $sql = implode("\n", (new PdoSchema(sqlite()))->statements('mysql'));

    expect($sql)->toContain('MEDIUMTEXT')
        ->toContain('ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')
        ->toContain('INDEX chatbot_conversations_owner (owner_id, updated_at)')
        ->not->toContain('CREATE INDEX');
});

it('writes PostgreSQL friendly SQL', function () {
    $sql = implode("\n", (new PdoSchema(sqlite()))->statements('pgsql'));

    expect($sql)->toContain('question TEXT')
        ->toContain('CREATE INDEX IF NOT EXISTS chatbot_conversations_owner')
        ->not->toContain('ENGINE');
});

it('refuses an unknown driver', function () {
    (new PdoSchema(sqlite()))->statements('oci');
})->throws(StorageException::class, '"oci" is not supported');
