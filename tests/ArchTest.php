<?php

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;

it('will not use debugging functions')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

it('uses strict types everywhere')
    ->expect('Juksgraphic\ChatBot')
    ->toUseStrictTypes();

it('keeps config classes immutable')
    ->expect('Juksgraphic\ChatBot\Config')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly()
    ->ignoring(BaseUrl::class);

it('makes every exception a ChatBotException')
    ->expect('Juksgraphic\ChatBot\Exceptions')
    ->toExtend(ChatBotException::class)
    ->ignoring(ChatBotException::class);

it('keeps contracts as interfaces')
    ->expect('Juksgraphic\ChatBot\Contracts')
    ->toBeInterfaces();

it('makes http and provider classes final')
    ->expect(['Juksgraphic\ChatBot\Http', 'Juksgraphic\ChatBot\Providers'])
    ->classes()
    ->toBeFinal();

it('keeps config free of other layers')
    ->expect('Juksgraphic\ChatBot\Config')
    ->toOnlyUse(['Juksgraphic\ChatBot\Exceptions']);

it('makes conversation classes and the facade final')
    ->expect(['Juksgraphic\ChatBot\Conversation', 'Juksgraphic\ChatBot\Prompt', 'Juksgraphic\ChatBot\Storage', 'Juksgraphic\ChatBot\Rag', 'Juksgraphic\ChatBot\Guard', 'Juksgraphic\ChatBot\Embeddings', 'Juksgraphic\ChatBot\Events', 'Juksgraphic\ChatBot\ChatBot'])
    ->classes()
    ->toBeFinal();
