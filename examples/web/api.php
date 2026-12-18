<?php

/*
 * POST /api.php  {"question": "...", "conversation": {...} | null}
 * → {"answer": {...}, "conversation": {...}}
 *
 * Guest mode: the browser keeps "conversation"
 * in localStorage and sends it back each time.
 */

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['error' => 'Use POST.'], 405);
}

$request = readRequest();
$chatBot = shopBot();

try {
    if ($request['conversation'] !== null) {
        $chatBot->import($request['conversation']);   // validated: bad data throws
    }

    $answer = $chatBot->ask($request['question']);

    sendJson(['answer' => $answer->toArray(), 'conversation' => $chatBot->export()]);
} catch (ConfigurationException $error) {
    sendJson(['error' => $error->getMessage()], 422);   // empty question, bad history
} catch (ChatBotException $error) {
    error_log('ChatBot: '.$error->getMessage());        // never show API details

    sendJson(['error' => 'The assistant is not available, try again later.'], 503);
}
