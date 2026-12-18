<?php

use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Loaders\TextLoader;

it('supports text and markdown files', function (string $path, bool $supported) {
    expect((new TextLoader)->supports($path))->toBe($supported);
})->with([
    ['faq.md', true],
    ['FAQ.MD', true],
    ['notes.txt', true],
    ['guide.markdown', true],
    ['data.json', false],
    ['file.pdf', false],
    ['no-extension', false],
]);

it('accepts custom extensions', function () {
    expect((new TextLoader(['csv']))->supports('a.CSV'))->toBeTrue()
        ->and((new TextLoader(['csv']))->supports('a.txt'))->toBeFalse();
});

it('reads a file with its name as source', function () {
    $document = (new TextLoader)->load(__DIR__.'/../../Fixtures/docs/horaires.txt');

    expect($document->source)->toBe('horaires.txt')
        ->and($document->content)->toContain('du lundi au vendredi');
});

it('removes the BOM and fixes line endings', function () {
    $path = tempnam(sys_get_temp_dir(), 'txt');
    file_put_contents($path, "\xEF\xBB\xBFLine 1\r\nLine 2\rLine 3");

    expect(TextLoader::readUtf8($path))->toBe("Line 1\nLine 2\nLine 3");
});

it('converts old Windows encoding to UTF-8', function () {
    $path = tempnam(sys_get_temp_dir(), 'txt');
    file_put_contents($path, "Livr\xE9 en \x80");   // "Livré en €" in Windows-1252

    expect(TextLoader::readUtf8($path))->toBe('Livré en €');
});

it('throws for a missing file', function () {
    (new TextLoader)->load('/no/such/file.txt');
})->throws(DocumentLoadException::class, 'cannot be read');
