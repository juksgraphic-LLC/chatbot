<?php

/*
 * Step 6 demo: answers from your documents (RAG).
 *
 * Documents: examples/docs (faq.md, produits.json, magasins.txt)
 *
 * Run (keys read from .env):
 *   php examples/step6-rag.php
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
    files: [__DIR__.'/docs'],
);

$chatBot
    ->name('Juks')
    ->behavior('Tu es le conseiller de la boutique JuksShoes. Réponds en deux phrases maximum.')
    ->language('fr')
    ->refusalMessage("Je n'ai pas cette information. Contactez le service client au 01 23 45 67 89.")
    ->strict()
    ->maxTokens(800);

$questions = [
    'Combien coûte la livraison en Suisse et en combien de temps ?',
    'Avez-vous des baskets de running en 45 ? Quel prix ?',
    'Le magasin de Paris est ouvert le lundi ?',
    'Vous vendez des sacs à main ?',
];

try {
    foreach ($questions as $question) {
        $answer = $chatBot->ask($question);

        echo "Q: {$answer->question}\nA: {$answer->content}\n";

        foreach ($answer->sources as $source) {
            printf("   source: %s (chunk %d, score %.2f)\n", $source->file, $source->chunkIndex, $source->score);
        }

        echo "\n";
    }

    // What a front-end receives
    echo "===== Last answer as JSON =====\n";
    echo json_encode($chatBot->lastAnswer()?->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (ChatBotException $error) {
    echo get_class($error), ': ', $error->getMessage(), PHP_EOL;
}
