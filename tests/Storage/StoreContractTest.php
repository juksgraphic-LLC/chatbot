<?php

use Juksgraphic\ChatBot\Contracts\ConversationStoreInterface;
use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Conversation\Conversation;
use Juksgraphic\ChatBot\Providers\Usage;
use Juksgraphic\ChatBot\Rag\Source;
use Juksgraphic\ChatBot\Storage\InMemoryStore;
use Juksgraphic\ChatBot\Storage\PdoStore;

// Every store must pass these tests
dataset('stores', [
    'memory' => fn () => new InMemoryStore,
    'sqlite' => fn () => (new PdoStore(sqlite()))->createTables(),
]);

/** A conversation with two full answers. */
function sampleConversation(string $id = 'chat-1'): Conversation
{
    return new Conversation($id, [
        new Answer('Q1 é', 'A1 ü', 'm', new Usage(1, 2, 3), false, new DateTimeImmutable('2026-12-18T10:00:00+00:00')),
        new Answer('Q2', 'A2', 'm', new Usage(4, 5, 9), true, new DateTimeImmutable('2026-12-18T10:01:00+00:00'), [
            new Source('faq.md', 3, 'Delivery takes 3 days.', 1.5),
        ]),
    ]);
}

it('returns null for an unknown id', function (ConversationStoreInterface $store) {
    expect($store->load('nope'))->toBeNull();
})->with('stores');

it('saves and loads the same conversation', function (ConversationStoreInterface $store) {
    $store->save(sampleConversation());

    expect($store->load('chat-1')->toArray())->toBe(sampleConversation()->toArray());
})->with('stores');

it('replaces older data on save', function (ConversationStoreInterface $store) {
    $conversation = sampleConversation();
    $store->save($conversation);

    $conversation->add(new Answer('Q3', 'A3'));
    $store->save($conversation);

    expect($store->load('chat-1')->questions())->toBe(['Q1 é', 'Q2', 'Q3']);

    $conversation->clear()->add(new Answer('New', 'Fresh'));
    $store->save($conversation);

    expect($store->load('chat-1')->questions())->toBe(['New']);
})->with('stores');

it('returns a copy, not the saved object', function (ConversationStoreInterface $store) {
    $conversation = sampleConversation();
    $store->save($conversation);

    $conversation->add(new Answer('Not saved', 'x'));

    expect($store->load('chat-1')->count())->toBe(2);
})->with('stores');

it('deletes a conversation and ignores unknown ids', function (ConversationStoreInterface $store) {
    $store->save(sampleConversation());

    $store->delete('chat-1');
    $store->delete('unknown');

    expect($store->load('chat-1'))->toBeNull()
        ->and($store->all())->toBe([]);
})->with('stores');

it('lists conversations, newest first', function (ConversationStoreInterface $store) {
    $store->save(sampleConversation('old'));
    usleep(2000);
    $store->save(sampleConversation('new'));

    $list = $store->all();

    expect(array_column($list, 'id'))->toBe(['new', 'old'])
        ->and($list[0])->toMatchArray(['title' => 'Q1 é', 'answers' => 2])
        ->and($list[0]['updatedAt'])->toStartWith(gmdate('Y-m-d'));
})->with('stores');

it('saves an empty conversation', function (ConversationStoreInterface $store) {
    $store->save(new Conversation('empty'));

    expect($store->load('empty')->isEmpty())->toBeTrue()
        ->and($store->all()[0]['title'])->toBe('');
})->with('stores');

it('keeps refused answers', function (ConversationStoreInterface $store) {
    $conversation = new Conversation('chat-r', [
        new Answer('Q1', 'A1', createdAt: new DateTimeImmutable('2026-12-18T10:00:00+00:00')),
        new Answer('Politics?', 'Sorry.', createdAt: new DateTimeImmutable('2026-12-18T10:01:00+00:00'), refusalReason: 'forbidden_topic'),
    ]);
    $store->save($conversation);

    expect($store->load('chat-r')->toArray())->toBe($conversation->toArray())
        ->and($store->load('chat-r')->answers()[1]->isRefused())->toBeTrue();
})->with('stores');
