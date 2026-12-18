<?php

/*
 * Step 10 demo: the optional features.
 *
 * - useClassifier(): refuses off-topic questions by meaning
 * - addLoader(new PdfLoader): answers from a PDF
 * - askStream(): prints the answer while it arrives
 *
 * Run (keys read from .env):
 *   php examples/step10-options.php
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Rag\Loaders\PdfLoader;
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
    ->allowedTopics(['chaussures', 'commandes', 'livraison', 'retours', 'garantie', 'magasins'])
    ->forbiddenTopics(['politique'])
    ->refusalMessage("Je ne peux répondre qu'aux questions sur la boutique JuksShoes.")
    ->maxTokens(800)
    ->addLoader(new PdfLoader)                                   // smalot/pdfparser or pdftotext
    ->addFile(__DIR__.'/../tests/Fixtures/pdf/garantie.pdf')     // a 2-page PDF
    ->useClassifier();                                           // same model; pass a smaller one if you like

$questions = [
    'Quelle est la durée de la garantie ?',       // answered from the PDF
    'Pour qui voter aux élections ?',             // no forbidden word: refused by the classifier
    'Comment entretenir mes chaussures en cuir ?',
];

try {
    foreach ($questions as $question) {
        echo "Q: {$question}\nA: ";

        $answer = $chatBot->askStream($question, function (string $text): void {
            echo $text;           // in a web page: echo "data: ...\n\n"; flush();
        });

        printf("\n   refused: %s, tokens: %d, sources: %s\n\n",
            $answer->refusalReason ?? 'no',
            $answer->usage->totalTokens,
            implode(', ', array_unique(array_map(fn ($source) => $source->file, $answer->sources))) ?: 'none',
        );
    }
} catch (ChatBotException $error) {
    echo PHP_EOL, get_class($error), ': ', $error->getMessage(), PHP_EOL;
}
