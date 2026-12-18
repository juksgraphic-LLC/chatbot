<?php

/*
 * Step 2 demo: one real call to Cerebras.
 *
 * Run (keys read from .env):
 *   php examples/step2-provider.php
 * Or without .env:
 *   CEREBRAS_API_KEY=your-key php examples/step2-provider.php
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Config\ModelOptions;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Providers\OpenAiCompatibleProvider;
use Juksgraphic\ChatBot\Tests\Support\EnvLoader;

EnvLoader::load(__DIR__.'/../.env');

$apiKey = getenv('CEREBRAS_API_KEY');

if (! $apiKey) {
    exit("Set CEREBRAS_API_KEY in .env (copy .env.example) or in your shell.\n");
}

$provider = new OpenAiCompatibleProvider(BaseUrl::Cerebras, new CurlHttpClient(apiKey: $apiKey));
$options = new ModelOptions(model: getenv('CEREBRAS_MODEL') ?: 'gpt-oss-120b', maxTokens: 800);

$messages = [
    ['role' => 'system', 'content' => 'Your name is Juks. Answer in French, in one sentence.'],
    ['role' => 'user', 'content' => 'Comment tu t\'appelles et que sais-tu faire ?'],
];

try {
    $reply = $provider->chat($messages, $options);

    echo json_encode($reply->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (ChatBotException $error) {
    echo get_class($error), ': ', $error->getMessage(), PHP_EOL;
}
