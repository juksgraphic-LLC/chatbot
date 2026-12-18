<?php

use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Conversation\Conversation;
use Juksgraphic\ChatBot\Embeddings\PdoVectorStore;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use Juksgraphic\ChatBot\Storage\PdoStore;

// Real MySQL, skipped without CHATBOT_TEST_MYSQL_DSN
// Uses tables with the "chatbot_test_" prefix, dropped after each test

/** Connect to the test MySQL database. */
function mysqlTestPdo(): PDO
{
    return new PDO(
        (string) getenv('CHATBOT_TEST_MYSQL_DSN'),
        getenv('CHATBOT_TEST_MYSQL_USER') ?: null,
        getenv('CHATBOT_TEST_MYSQL_PASSWORD') ?: null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

afterEach(function () {
    if (getenv('CHATBOT_TEST_MYSQL_DSN')) {
        mysqlTestPdo()->exec('DROP TABLE IF EXISTS chatbot_test_answers, chatbot_test_conversations, chatbot_test_vectors');
    }
});

it('saves, lists and deletes on MySQL', function () {
    $store = (new PdoStore(mysqlTestPdo(), ownerId: 7, prefix: 'chatbot_test_'))->createTables()->createTables();
    $conversation = new Conversation('mysql-chat', [new Answer('Question é 🎉', str_repeat('Long answer. ', 6000))]);

    $store->save($conversation);

    expect($store->load('mysql-chat')->toArray())->toBe($conversation->toArray())
        ->and($store->all()[0])->toMatchArray(['id' => 'mysql-chat', 'answers' => 1]);

    $store->delete('mysql-chat');

    expect($store->load('mysql-chat'))->toBeNull();
})->group('mysql')->skip(fn () => ! getenv('CHATBOT_TEST_MYSQL_DSN'), 'Set CHATBOT_TEST_MYSQL_DSN to run MySQL tests.');

it('keeps owners apart on MySQL', function () {
    $pdo = mysqlTestPdo();
    (new PdoStore($pdo, ownerId: 1, prefix: 'chatbot_test_'))->createTables()->save(new Conversation('c', [new Answer('Q', 'A')]));

    expect((new PdoStore($pdo, ownerId: 2, prefix: 'chatbot_test_'))->load('c'))->toBeNull()
        ->and(fn () => (new PdoStore($pdo, ownerId: 2, prefix: 'chatbot_test_'))->save(new Conversation('c')))
        ->toThrow(StorageException::class);
})->group('mysql')->skip(fn () => ! getenv('CHATBOT_TEST_MYSQL_DSN'), 'Set CHATBOT_TEST_MYSQL_DSN to run MySQL tests.');

it('keeps refusals on MySQL', function () {
    $store = (new PdoStore(mysqlTestPdo(), ownerId: 7, prefix: 'chatbot_test_'))->createTables();
    $store->save(new Conversation('r', [Answer::refusal('Politique ?', 'Non.', 'forbidden_topic')]));

    expect($store->load('r')->answers()[0]->refusalReason)->toBe('forbidden_topic');
})->group('mysql')->skip(fn () => ! getenv('CHATBOT_TEST_MYSQL_DSN'), 'Set CHATBOT_TEST_MYSQL_DSN to run MySQL tests.');

it('keeps vectors on MySQL', function () {
    $pdo = mysqlTestPdo();
    $store = (new PdoVectorStore($pdo, 'chatbot_test_'))->createTable();

    $store->save(['a' => [0.5, -0.25], 'b' => [1.0]]);
    $store->save(['a' => [0.75]]);

    expect($store->find(['a', 'b', 'c']))->toEqualCanonicalizing(['a' => [0.75], 'b' => [1.0]])
        ->and($store->count())->toBe(2);
})->group('mysql')->skip(fn () => ! getenv('CHATBOT_TEST_MYSQL_DSN'), 'Set CHATBOT_TEST_MYSQL_DSN to run MySQL tests.');
