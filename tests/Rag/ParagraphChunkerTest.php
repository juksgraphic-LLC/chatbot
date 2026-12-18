<?php

use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\Document;
use Juksgraphic\ChatBot\Rag\ParagraphChunker;

/** Chunk texts of a document. */
function chunkTexts(string $content, int $max = 100, int $overlap = 0): array
{
    $chunks = (new ParagraphChunker($max, $overlap))->chunk(new Document('doc.md', $content));

    return array_map(fn (Chunk $chunk) => $chunk->text, $chunks);
}

it('keeps a short document in one chunk', function () {
    $chunks = (new ParagraphChunker)->chunk(new Document('a.txt', "Hello.\n\nSecond paragraph."));

    expect($chunks)->toHaveCount(1)
        ->and($chunks[0]->text)->toBe("Hello.\n\nSecond paragraph.")
        ->and($chunks[0]->source)->toBe('a.txt')
        ->and($chunks[0]->index)->toBe(0)
        ->and($chunks[0]->id())->toBe('a.txt#0');
});

it('packs paragraphs up to the size limit', function () {
    $paragraph = str_repeat('word ', 11).'end.';   // 59 characters

    $texts = chunkTexts("{$paragraph}\n\n{$paragraph}\n\n{$paragraph}");

    expect($texts)->toHaveCount(3)
        ->and(array_map(mb_strlen(...), $texts))->each->toBeLessThanOrEqual(100);
});

it('splits long paragraphs by sentences', function () {
    $sentence = 'This sentence has exactly fifty characters in it.';   // 49 + space

    $texts = chunkTexts(str_repeat($sentence.' ', 5));

    expect($texts)->toHaveCount(3)
        ->and($texts[0])->toBe("{$sentence} {$sentence}");
});

it('cuts a huge word without losing text', function () {
    $texts = chunkTexts(str_repeat('x', 250));

    expect(implode('', $texts))->toBe(str_repeat('x', 250))
        ->and($texts)->toHaveCount(3);
});

it('repeats the markdown title in each chunk', function () {
    $body = str_repeat('Delivery takes three days in France. ', 2);

    $texts = chunkTexts("## Delivery\n{$body}\n\n{$body}", 120);

    expect($texts)->toHaveCount(2)
        ->and($texts[0])->toStartWith('## Delivery')
        ->and($texts[1])->toStartWith('## Delivery');
});

it('starts a new section without the old title', function () {
    $body = str_repeat('Some words here. ', 5);

    $texts = chunkTexts("## One\n\n{$body}\n\n## Two\n\n{$body}", 120);

    expect($texts[1])->toStartWith('## Two')
        ->and($texts[1])->not->toContain('## One');
});

it('adds an overlap from the previous chunk', function () {
    $texts = chunkTexts(
        "First paragraph ends with the words alpha beta gamma.\n\nSecond paragraph is here and it is long enough to not fit.",
        100,
        20,
    );

    expect($texts)->toHaveCount(2)
        ->and($texts[1])->toStartWith('…')
        ->and($texts[1])->toContain('beta gamma.')
        ->and($texts[1])->toEndWith('long enough to not fit.');
});

it('returns nothing for an empty document', function () {
    expect(chunkTexts("  \n\n  "))->toBe([])
        ->and(chunkTexts("# Only a title\n\n## And another"))->toBe([]);
});

it('keeps the last chunk of a markdown file', function () {
    $texts = chunkTexts("# Shop\n\n## Delivery\n\nWe deliver in Belgium and Switzerland.", 100);

    expect($texts)->toBe(["# Shop\n\n## Delivery\n\nWe deliver in Belgium and Switzerland."]);
});

it('refuses invalid sizes', function (int $max, int $overlap) {
    expect(fn () => new ParagraphChunker($max, $overlap))->toThrow(ConfigurationException::class);
})->with([
    'too small' => [50, 0],
    'negative overlap' => [500, -1],
    'overlap too big' => [500, 300],
]);
