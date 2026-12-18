<?php

use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\Source;

it('is built from a chunk', function () {
    $source = Source::fromChunk(new Chunk('faq.md', 2, 'Text'), 1.23456);

    expect($source->toArray())->toBe(['file' => 'faq.md', 'chunk' => 2, 'excerpt' => 'Text', 'score' => 1.2346]);
});

it('shortens the excerpt and cleans spaces', function () {
    $source = new Source('a', 0, "Line one\n\n".str_repeat('long ', 100), 1);

    expect(mb_strlen($source->excerpt()))->toBeLessThanOrEqual(Source::EXCERPT_LENGTH)
        ->and($source->excerpt())->toStartWith('Line one long')
        ->and($source->excerpt())->toEndWith('…');
});

it('is rebuilt from its array', function () {
    $data = ['file' => 'faq.md', 'chunk' => 1, 'excerpt' => 'Short', 'score' => 2.5];

    expect(Source::fromArray($data)->toArray())->toBe($data);
});
