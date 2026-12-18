<?php

use Juksgraphic\ChatBot\Conversation\Message;
use Juksgraphic\ChatBot\Conversation\Role;

it('creates messages for each role', function () {
    expect(Message::system('a')->role)->toBe(Role::System)
        ->and(Message::user('b')->role)->toBe(Role::User)
        ->and(Message::assistant('c')->role)->toBe(Role::Assistant);
});

it('exports the API format', function () {
    expect(Message::user('Hi')->toArray())->toBe(['role' => 'user', 'content' => 'Hi']);
});
