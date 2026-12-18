<?php

/*
 * Step 4 demo: a named bot with a scope.
 *
 * Run (keys read from .env):
 *   php examples/step4-persona.php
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

$chatBot
    ->name('Juks')
    ->behavior('Tu es le conseiller de la boutique en ligne JuksShoes. Sois chaleureux et réponds en deux phrases maximum.')
    ->language('fr')
    ->allowedTopics(['chaussures', 'commandes', 'livraison', 'retours'])
    ->forbiddenTopics(['politique', 'conseils médicaux'])
    ->refusalMessage("Désolé, je ne peux répondre qu'aux questions sur la boutique JuksShoes.")
    ->maxTokens(800);

// Show what the model receives
echo "===== System prompt =====\n", $chatBot->systemPrompt(), "\n\n";

try {
    $chatBot->ask('Bonjour, comment tu t\'appelles ?');
    $chatBot->ask('Quels sont vos délais de livraison ?');
    $chatBot->ask('Donne-moi une recette de gâteau au chocolat.');
    $chatBot->ask('What is your name? Answer in English please.');

    echo "===== Answers =====\n";

    foreach ($chatBot->answers() as $answer) {
        echo 'Q: ', $answer['question'], "\nA: ", $answer['answer'], "\n\n";
    }

    // Settings you can save in a database
    echo "===== config() =====\n", json_encode($chatBot->config(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (ChatBotException $error) {
    echo get_class($error), ': ', $error->getMessage(), PHP_EOL;
}
