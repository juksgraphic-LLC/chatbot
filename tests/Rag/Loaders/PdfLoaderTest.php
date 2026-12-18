<?php

use Juksgraphic\ChatBot\Contracts\PdfExtractorInterface;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Loaders\PdfLoader;
use Juksgraphic\ChatBot\Rag\Loaders\PdfParserExtractor;
use Juksgraphic\ChatBot\Rag\Loaders\PdftotextExtractor;

/** Path of the test PDF. */
function testPdf(): string
{
    return __DIR__.'/../../Fixtures/pdf/garantie.pdf';
}

/** Path of the fake pdftotext program. */
function fakePdftotext(): string
{
    return __DIR__.'/../../Fixtures/bin/fake-pdftotext';
}

it('supports .pdf files only', function () {
    expect((new PdfLoader)->supports('Guide.PDF'))->toBeTrue()
        ->and((new PdfLoader)->supports('guide.md'))->toBeFalse();
});

it('reads a real PDF with pdfparser, one paragraph per page', function () {
    $document = (new PdfLoader(new PdfParserExtractor))->load(testPdf());

    expect($document->source)->toBe('garantie.pdf')
        ->and($document->content)->toContain("garantie de 2 ans.\nLa garantie couvre les défauts")
        ->toContain("semelle.\n\nEntretien")
        ->toContain("N'utilisez jamais de machine à laver.");
});

it('picks pdfparser when it is installed', function () {
    expect(PdfLoader::pickExtractor())->toBeInstanceOf(PdfParserExtractor::class);
});

it('reads a PDF with pdftotext', function () {
    $document = (new PdfLoader(new PdftotextExtractor(fakePdftotext())))->load(testPdf());

    expect($document->content)->toBe("Page one\n\nPage two");
})->skipOnWindows();

it('reports a pdftotext error', function () {
    (new PdftotextExtractor(fakePdftotext()))->extract('/tmp/not-a-pdf.txt');
})->throws(DocumentLoadException::class, "Couldn't open file")->skipOnWindows();

it('tells if pdftotext can run', function () {
    expect(PdftotextExtractor::isAvailable(fakePdftotext()))->toBeTrue()
        ->and(PdftotextExtractor::isAvailable('/no/such/pdftotext'))->toBeFalse();
})->skipOnWindows();

it('refuses a PDF without text', function () {
    $empty = new class implements PdfExtractorInterface
    {
        public function extract(string $path): string
        {
            return " \n\f ";
        }
    };

    (new PdfLoader($empty))->load(testPdf());
})->throws(DocumentLoadException::class, 'needs OCR');

it('refuses a broken PDF', function () {
    (new PdfLoader(new PdfParserExtractor))->load(__DIR__.'/../../Fixtures/docs/ignore.pdf');
})->throws(DocumentLoadException::class, 'cannot be read');

it('refuses a missing file', function () {
    (new PdfLoader)->load('/no/such/file.pdf');
})->throws(DocumentLoadException::class);

it('cleans spaces, control characters and empty lines', function () {
    expect(PdfLoader::clean("  Un\u{00A0}\u{00A0}texte\x07  \r\n\r\n\r\n\r\nDeux\tmots  "))->toBe("Un texte\n\nDeux mots");
});
