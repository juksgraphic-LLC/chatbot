<?php

/*
 * POST /stream.php  {"question": "...", "conversation": {...} | null}
 * → text/event-stream:
 *   event: text   data: {"text": "..."}     (many times)
 *   event: done   data: {"answer": {...}, "conversation": {...}}
 *   event: error  data: {"error": "..."}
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

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');   // nginx: do not buffer

// Send each event at once
while (ob_get_level() > 0) {
    ob_end_flush();
}

/**
 * Send one Server-Sent Event.
 *
 * @param  string  $event  Event name.
 * @param  array<string, mixed>  $data  Event data.
 * @return void
 */
function sendEvent(string $event, array $data): void
{
    echo "event: {$event}\ndata: ".json_encode($data, JSON_UNESCAPED_UNICODE)."\n\n";
    flush();
}

try {
    if ($request['conversation'] !== null) {
        $chatBot->import($request['conversation']);
    }

    $answer = $chatBot->askStream($request['question'], fn (string $text) => sendEvent('text', ['text' => $text]));

    sendEvent('done', ['answer' => $answer->toArray(), 'conversation' => $chatBot->export()]);
} catch (ConfigurationException $error) {
    sendEvent('error', ['error' => $error->getMessage()]);
} catch (ChatBotException $error) {
    error_log('ChatBot: '.$error->getMessage());

    sendEvent('error', ['error' => 'The assistant is not available, try again later.']);
}
