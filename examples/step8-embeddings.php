<?php

/*
 * Step 8 demo: search by meaning with embeddings.
 *
 * Chat: Cerebras. Embeddings: another provider (Cerebras has none).
 * Vectors are cached in examples/.cache/vectors.json:
 * run it twice, the second run embeds only the questions.
 *
 * Run (keys read from .env, see .env.example):
 *   php examples/step8-embeddings.php
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Embeddings\JsonFileVectorStore;
use Juksgraphic\ChatBot\Embeddings\OpenAiCompatibleEmbedder;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Tests\Support\EnvLoader;

EnvLoader::load(__DIR__.'/../.env');

$apiKey = getenv('CEREBRAS_API_KEY');
$embedUrl = getenv('EMBEDDINGS_BASE_URL');
$embedModel = getenv('EMBEDDINGS_MODEL');

if (! $apiKey || ! $embedUrl || ! $embedModel) {
    exit("Set CEREBRAS_API_KEY, EMBEDDINGS_BASE_URL and EMBEDDINGS_MODEL in .env (see .env.example).\n");
}

$questions = [
    'Mon paquet arrive quand ?',    // no shared word with the documents
    'Je peux payer en plusieurs fois ?',
    'Vous vendez des sacs à main ?',
];

/**
 * Build the shop bot.
 *
 * @param  string  $apiKey  Cerebras key.
 * @return ChatBot
 */
function shopBot(string $apiKey): ChatBot
{
    return (new ChatBot(
        model: getenv('CEREBRAS_MODEL') ?: 'gpt-oss-120b',
        baseUrl: BaseUrl::Cerebras,
        client: new CurlHttpClient(apiKey: $apiKey),
        files: [__DIR__.'/docs'],
    ))
        ->name('Juks')
        ->behavior('Tu es le conseiller de la boutique JuksShoes. Réponds en deux phrases maximum.')
        ->language('fr')
        ->refusalMessage("Je n'ai pas cette information. Contactez le service client au 01 23 45 67 89.")
        ->strict()
        ->maxTokens(800);
}

try {
    // 1. Keywords only (step 6)
    echo "===== Keywords only =====\n";
    $keywords = shopBot($apiKey);

    foreach ($questions as $question) {
        printf("%s\n   sources: %s\n", $question, implode(', ', array_map(fn ($s) => $s->file, $keywords->search($question))) ?: 'none');
    }

    // 2. Hybrid: keywords + embeddings
    is_dir(__DIR__.'/.cache') || mkdir(__DIR__.'/.cache');

    $embedder = new OpenAiCompatibleEmbedder(
        $embedUrl,
        new CurlHttpClient(apiKey: getenv('EMBEDDINGS_API_KEY') ?: null),
        $embedModel,
    );

    $chatBot = shopBot($apiKey)->embeddings($embedder, new JsonFileVectorStore(__DIR__.'/.cache/vectors.json'));

    echo "\n===== Hybrid (keywords + embeddings) =====\n";

    foreach ($questions as $question) {
        $answer = $chatBot->ask($question);

        printf("Q: %s\nA: %s\n", $answer->question, $answer->content);
        printf("   refused: %s, tokens: %d\n", $answer->refusalReason ?? 'no', $answer->usage->totalTokens);

        foreach ($answer->sources as $source) {
            printf("   source: %s (chunk %d, score %.4f)\n", $source->file, $source->chunkIndex, $source->score);
        }

        echo "\n";
    }
} catch (ChatBotException $error) {
    echo get_class($error), ': ', $error->getMessage(), PHP_EOL;
}
