<?php

/*
 * Step 3 demo: a short chat with memory.
 *
 * Run (keys read from .env):
 *   php examples/step3-chatbot.php
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Tests\Support\EnvLoader;

EnvLoader::load(__DIR__.'/../.env');

$apiKey = getenv('CEREBRAS_API_KEY');

if (! $apiKey) {
    exit("Set CEREBRAS_API_KEY in .env (copy .env.example) or in your shell.\n");
}

$chatBot = new ChatBot(
    model: getenv('CEREBRAS_MODEL') ?: 'gpt-oss-120b',
    baseUrl: BaseUrl::Cerebras,
    client: new CurlHttpClient(apiKey: $apiKey),
);

$chatBot->temperature(0.3)->maxTokens(800)->historyLimit(10);

try {
    $chatBot->ask("Je m'appelle Kingsley et je vends des chaussures. Réponds en une phrase.");
    $chatBot->ask('Comment je m\'appelle et qu\'est-ce que je vends ? Une phrase.');

    // What a front-end would receive
    echo json_encode([
        'conversationId' => $chatBot->history()->id,
        'questions' => $chatBot->questions(),
        'answers' => $chatBot->answers(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (ChatBotException $error) {
    echo get_class($error), ': ', $error->getMessage(), PHP_EOL;
}
