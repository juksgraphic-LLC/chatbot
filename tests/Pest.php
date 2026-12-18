<?php

use Juksgraphic\ChatBot\Tests\Support\EnvLoader;

// Read local keys for live tests
EnvLoader::load(__DIR__.'/../.env');

/**
 * A typical successful API reply.
 *
 * @param  string  $content  Text of the model reply.
 * @return array<string, mixed>
 */
function apiReply(string $content = 'Hello!'): array
{
    return [
        'id' => 'chatcmpl-1',
        'model' => 'llama-3.3-70b',
        'choices' => [[
            'index' => 0,
            'message' => ['role' => 'assistant', 'content' => $content],
            'finish_reason' => 'stop',
        ]],
        'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 3, 'total_tokens' => 13],
    ];
}

/**
 * A fresh in-memory SQLite connection.
 *
 * @return PDO
 */
function sqlite(): PDO
{
    return new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
