<?php

/*
 * Step 9 demo: production helpers.
 *
 * - RetryingHttpClient: retries 429 / 5xx / network errors
 * - logger(): every event to a PSR-3 logger (here: the screen)
 * - on(): a hook that adds up the tokens
 * - indexCache(): files are cut once, kept in examples/.cache
 *
 * Run (keys read from .env); embeddings are used when EMBEDDINGS_* is set:
 *   php examples/step9-production.php
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Embeddings\JsonFileVectorStore;
use Juksgraphic\ChatBot\Embeddings\OpenAiCompatibleEmbedder;
use Juksgraphic\ChatBot\Events\ChatEvent;
use Juksgraphic\ChatBot\Events\Event;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Http\RetryingHttpClient;
use Juksgraphic\ChatBot\Rag\FileIndexCache;
use Juksgraphic\ChatBot\Tests\Support\EnvLoader;
use Psr\Log\AbstractLogger;

EnvLoader::load(__DIR__.'/../.env');

$apiKey = getenv('CEREBRAS_API_KEY');

if (! $apiKey) {
    exit("Set CEREBRAS_API_KEY in .env (copy .env.example) or in your shell.\n");
}

// Any PSR-3 logger works: Monolog, Laravel Log...
$logger = new class extends AbstractLogger
{
    public function log($level, string|Stringable $message, array $context = []): void
    {
        printf("   [%s] %s %s\n", $level, $message, json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
};

is_dir(__DIR__.'/.cache') || mkdir(__DIR__.'/.cache');

$chatBot = new ChatBot(
    model: getenv('CEREBRAS_MODEL') ?: 'gpt-oss-120b',
    baseUrl: BaseUrl::Cerebras,
    client: new RetryingHttpClient(new CurlHttpClient(apiKey: $apiKey), retries: 2, logger: $logger),
    files: [__DIR__.'/docs'],
);

$chatBot
    ->name('Juks')
    ->behavior('Tu es le conseiller de la boutique JuksShoes. Réponds en une phrase.')
    ->language('fr')
    ->forbiddenTopics(['politique'])
    ->refusalMessage("Je n'ai pas cette information.")
    ->strict()
    ->maxTokens(800)
    ->indexCache(new FileIndexCache(__DIR__.'/.cache'))
    ->logger($logger);

if (getenv('EMBEDDINGS_BASE_URL') && getenv('EMBEDDINGS_MODEL')) {
    $chatBot->embeddings(
        new OpenAiCompatibleEmbedder(
            (string) getenv('EMBEDDINGS_BASE_URL'),
            new RetryingHttpClient(new CurlHttpClient(apiKey: getenv('EMBEDDINGS_API_KEY') ?: null), logger: $logger),
            (string) getenv('EMBEDDINGS_MODEL'),
        ),
        new JsonFileVectorStore(__DIR__.'/.cache/vectors.json'),
    );
    echo "Search: hybrid (keywords + embeddings)\n\n";
} else {
    echo "Search: keywords only (set EMBEDDINGS_* for hybrid)\n\n";
}

// Hook: add up the tokens of this run
$tokens = 0;
$chatBot->on(Event::Answered, function (ChatEvent $event) use (&$tokens) {
    $tokens += $event->answer?->usage->totalTokens ?? 0;
});

try {
    foreach (['Combien coûte la livraison en Suisse ?', 'Et la politique ?', 'Mon paquet arrive quand ?'] as $question) {
        echo "Q: {$question}\n";
        $answer = $chatBot->ask($question);
        echo "A: {$answer->content}\n\n";
    }

    echo "Chat tokens used in this run: {$tokens}\n";
} catch (ChatBotException $error) {
    echo get_class($error), ': ', $error->getMessage(), PHP_EOL;
}
