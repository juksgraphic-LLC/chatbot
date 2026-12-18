<?php

/*
 * Builds the shop bot for api.php and stream.php.
 *
 * In your app: read keys from your own config,
 * not from this example .env loader.
 */

declare(strict_types=1);

require __DIR__.'/../../vendor/autoload.php';

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Http\RetryingHttpClient;
use Juksgraphic\ChatBot\Rag\FileIndexCache;
use Juksgraphic\ChatBot\Tests\Support\EnvLoader;

EnvLoader::load(__DIR__.'/../../.env');

/**
 * Create the bot used by every endpoint.
 *
 * @return ChatBot
 */
function shopBot(): ChatBot
{
    $cache = __DIR__.'/../.cache';
    is_dir($cache) || mkdir($cache, 0775, true);

    return (new ChatBot(
        model: getenv('CEREBRAS_MODEL') ?: 'gpt-oss-120b',
        baseUrl: BaseUrl::Cerebras,
        client: new RetryingHttpClient(new CurlHttpClient(apiKey: (string) getenv('CEREBRAS_API_KEY')), retries: 1),
        files: [__DIR__.'/../docs'],
    ))
        ->name('Juks')
        ->behavior('Tu es le conseiller de la boutique JuksShoes. Réponds en deux phrases maximum.')
        ->language('fr')
        ->forbiddenTopics(['politique'])
        ->refusalMessage("Je n'ai pas cette information. Contactez le service client au 01 23 45 67 89.")
        ->strict()
        ->maxTokens(800)
        ->indexCache(new FileIndexCache($cache));
}

/**
 * Read the JSON body of the request.
 *
 * @return array{question: string, conversation: array<string, mixed>|null}
 */
function readRequest(): array
{
    $data = json_decode((string) file_get_contents('php://input'), true);
    $data = is_array($data) ? $data : [];

    return [
        'question' => mb_substr(is_string($data['question'] ?? null) ? $data['question'] : '', 0, 2000),
        'conversation' => is_array($data['conversation'] ?? null) ? $data['conversation'] : null,
    ];
}

/**
 * Send a JSON reply and stop.
 *
 * @param  array<string, mixed>  $data  Reply body.
 * @param  int  $status  HTTP status.
 * @return never
 */
function sendJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
