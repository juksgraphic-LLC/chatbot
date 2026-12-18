<?php

/*
 * Local test server, started with "php -S".
 *
 * /echo        returns the request as JSON
 * /status/{n}  returns status n with a header
 * /slow        waits 3 seconds
 * /sse         streams three chat chunks
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

header('Content-Type: application/json');

if (preg_match('#^/status/(\d{3})$#', $path, $match)) {
    http_response_code((int) $match[1]);
    header('Retry-After: 12');
    echo json_encode(['error' => ['message' => 'Fake error '.$match[1]]]);

    return;
}

if (str_starts_with($path, '/sse')) {
    header('Content-Type: text/event-stream');

    foreach (['Bon', 'jour', ' !'] as $piece) {
        echo 'data: '.json_encode(['model' => 'echo', 'choices' => [['delta' => ['content' => $piece]]]])."\n\n";
        flush();
        usleep(20000);
    }

    echo 'data: '.json_encode(['model' => 'echo', 'choices' => [['delta' => [], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 3, 'total_tokens' => 4]])."\n\n";
    echo "data: [DONE]\n\n";

    return;
}

if ($path === '/slow') {
    sleep(3);
}

echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'content_type' => $_SERVER['CONTENT_TYPE'] ?? null,
    'custom' => $_SERVER['HTTP_X_CUSTOM'] ?? null,
    'body' => json_decode(file_get_contents('php://input'), true),
]);
