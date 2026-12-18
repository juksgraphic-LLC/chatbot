<?php

/*
 * Step 5 demo: save and restore conversations.
 *
 * Part 1: logged-in user, saved in SQLite, two "requests".
 * Part 2: guest user, export() / import() like localStorage.
 *
 * Run (keys read from .env):
 *   php examples/step5-storage.php
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Storage\PdoStore;
use Juksgraphic\ChatBot\Tests\Support\EnvLoader;

EnvLoader::load(__DIR__.'/../.env');

$apiKey = getenv('CEREBRAS_API_KEY');

if (! $apiKey) {
    exit("Set CEREBRAS_API_KEY in .env (copy .env.example) or in your shell.\n");
}

/** Build the same shop bot for every "request". */
function makeBot(string $apiKey): ChatBot
{
    return (new ChatBot(
        model: getenv('CEREBRAS_MODEL') ?: 'gpt-oss-120b',
        baseUrl: BaseUrl::Cerebras,
        client: new CurlHttpClient(apiKey: $apiKey),
    ))
        ->name('Juks')
        ->behavior('Tu es le conseiller de la boutique JuksShoes. Une phrase maximum.')
        ->language('fr')
        ->maxTokens(800);
}

$databaseFile = sys_get_temp_dir().'/juks-chatbot-demo.sqlite';
$pdo = new PDO("sqlite:{$databaseFile}", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

try {
    // ---------- Part 1: logged-in user 42 ----------
    echo "===== Part 1: database (user 42) =====\n";

    // Request 1: a new chat
    $store = (new PdoStore($pdo, ownerId: 42))->createTables();
    $bot = makeBot($apiKey)->store($store);
    $bot->ask('Je cherche des baskets taille 43 pour courir.');
    $conversationId = $bot->conversationId();
    echo "Saved conversation: {$conversationId}\n";

    // Request 2: a new PHP object, same conversation
    $bot = makeBot($apiKey)->store(new PdoStore($pdo, ownerId: 42))->conversation($conversationId);
    $answer = $bot->ask('Quelle taille je t\'ai donnée ?');
    echo "Q: {$answer->question}\nA: {$answer->content}\n\n";

    echo "Conversations of user 42:\n", json_encode($bot->conversations(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n\n";

    // User 7 cannot read it
    $other = makeBot($apiKey)->store(new PdoStore($pdo, ownerId: 7));
    echo 'User 7 sees ', count($other->conversations()), " conversation(s).\n\n";

    // ---------- Part 2: guest with localStorage ----------
    echo "===== Part 2: guest (localStorage) =====\n";

    $guest = makeBot($apiKey);
    $guest->ask('Bonjour, vous livrez en Belgique ?');

    // Server -> browser: JSON stored in localStorage
    $localStorage = json_encode($guest->export(), JSON_UNESCAPED_UNICODE);
    echo 'localStorage size: ', strlen($localStorage), " bytes\n";

    // Browser -> server on the next request
    $guest = makeBot($apiKey)->import(json_decode($localStorage, true));
    $answer = $guest->ask('Et quelle était ma question précédente ?');
    echo "Q: {$answer->question}\nA: {$answer->content}\n";
} catch (ChatBotException $error) {
    echo get_class($error), ': ', $error->getMessage(), PHP_EOL;
} finally {
    @unlink($databaseFile);
}
