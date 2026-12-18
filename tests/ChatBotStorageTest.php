<?php

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use Juksgraphic\ChatBot\Http\FakeHttpClient;
use Juksgraphic\ChatBot\Storage\InMemoryStore;
use Juksgraphic\ChatBot\Storage\PdoStore;

/** A chatbot whose fake client answers A1, A2... */
function storageBot(int $replies = 3): ChatBot
{
    $client = new FakeHttpClient;

    for ($i = 1; $i <= $replies; $i++) {
        $client->push(FakeHttpClient::response(apiReply("A{$i}")));
    }

    return new ChatBot('m', BaseUrl::Cerebras, $client);
}

it('saves after each answer', function () {
    $store = new InMemoryStore;
    $bot = storageBot()->store($store);

    $bot->ask('Q1');
    $bot->ask('Q2');

    expect($store->load($bot->conversationId())->questions())->toBe(['Q1', 'Q2']);
});

it('continues a saved conversation in a new request', function () {
    $pdo = sqlite();
    $store = (new PdoStore($pdo, ownerId: 5))->createTables();

    // First HTTP request
    $first = storageBot()->store($store);
    $first->ask('My name is Kim.');
    $id = $first->conversationId();

    // Second HTTP request, new ChatBot object
    $client = new FakeHttpClient([FakeHttpClient::response(apiReply('You are Kim.'))]);
    $second = (new ChatBot('m', BaseUrl::Cerebras, $client))->store(new PdoStore($pdo, ownerId: 5))->conversation($id);
    $second->ask('Who am I?');

    $sent = array_slice($client->lastRequest()['body']['messages'], 1);

    expect($sent)->toBe([
        ['role' => 'user', 'content' => 'My name is Kim.'],
        ['role' => 'assistant', 'content' => 'A1'],
        ['role' => 'user', 'content' => 'Who am I?'],
    ])->and($second->questions())->toBe(['My name is Kim.', 'Who am I?']);
});

it('lists saved conversations', function () {
    $store = new InMemoryStore;

    storageBot()->store($store)->ask('First chat');
    storageBot()->store($store)->ask('Second chat');

    expect(array_column(storageBot()->store($store)->conversations(), 'title'))->toBe(['Second chat', 'First chat']);
});

it('deletes the current conversation and starts a new one', function () {
    $store = new InMemoryStore;
    $bot = storageBot()->store($store);
    $bot->ask('Q1');
    $oldId = $bot->conversationId();

    $bot->deleteConversation();

    expect($store->load($oldId))->toBeNull()
        ->and($bot->conversationId())->not->toBe($oldId)
        ->and($bot->questions())->toBe([]);
});

it('throws for an unknown conversation id', function () {
    storageBot()->store(new InMemoryStore)->conversation('missing');
})->throws(StorageException::class, '"missing" does not exist');

it('needs a store for storage methods', function (string $method, array $arguments) {
    expect(fn () => storageBot()->{$method}(...$arguments))->toThrow(StorageException::class, "{$method}() needs a store");
})->with([
    'conversation' => ['conversation', ['x']],
    'conversations' => ['conversations', []],
    'deleteConversation' => ['deleteConversation', []],
]);

it('exports and imports a conversation (localStorage)', function () {
    $bot = storageBot();
    $bot->ask('Q1');
    $bot->ask('Q2');

    // Like a browser: JSON out, JSON back in
    $saved = json_decode(json_encode($bot->export()), true);

    $client = new FakeHttpClient([FakeHttpClient::response(apiReply('A3'))]);
    $restored = (new ChatBot('m', BaseUrl::Cerebras, $client))->import($saved);
    $restored->ask('Q3');

    expect($restored->conversationId())->toBe($saved['id'])
        ->and($restored->questions())->toBe(['Q1', 'Q2', 'Q3'])
        ->and($client->lastRequest()['body']['messages'])->toHaveCount(6);
});

it('saves an imported guest conversation once the user logs in', function () {
    $guest = storageBot();
    $guest->ask('Guest question');
    $fromBrowser = $guest->export();

    $store = (new PdoStore(sqlite(), ownerId: 9))->createTables();
    $user = storageBot()->store($store)->import($fromBrowser);
    $user->ask('Now logged in');

    expect($store->load($fromBrowser['id'])->questions())->toBe(['Guest question', 'Now logged in']);
});

it('refuses invalid imported data', function (array $data) {
    expect(fn () => storageBot()->import($data))->toThrow(ConfigurationException::class);
})->with([
    'unsafe id' => [['id' => "1' OR '1'='1", 'answers' => []]],
    'bad answers' => [['answers' => 'nope']],
    'answer without text' => [['answers' => [['question' => 'Q']]]],
]);

it('does not save a failed question', function () {
    $store = new InMemoryStore;
    $client = new FakeHttpClient([FakeHttpClient::response(['message' => 'Down'], 500)]);
    $bot = (new ChatBot('m', BaseUrl::Cerebras, $client))->store($store);

    try {
        $bot->ask('Q');
    } catch (Exception) {
    }

    expect($store->all())->toBe([]);
});
