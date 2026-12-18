<?php

use Juksgraphic\ChatBot\Contracts\RetrieverInterface;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\Document;
use Juksgraphic\ChatBot\Rag\KnowledgeBase;
use Juksgraphic\ChatBot\Rag\Loaders\TextLoader;
use Juksgraphic\ChatBot\Rag\Source;

/** Path of the test documents. */
function docsPath(string $file = ''): string
{
    return __DIR__.'/../Fixtures/docs'.($file === '' ? '' : "/{$file}");
}

it('starts empty', function () {
    $knowledge = new KnowledgeBase;

    expect($knowledge->isEmpty())->toBeTrue()
        ->and($knowledge->search('livraison'))->toBe([])
        ->and($knowledge->chunks())->toBe([]);
});

it('adds files and finds answers in them', function () {
    $knowledge = (new KnowledgeBase)->addFile(docsPath('faq.md'))->addFile(docsPath('horaires.txt'));

    $sources = $knowledge->search('Quels sont les horaires du service client ?');

    expect($knowledge->isEmpty())->toBeFalse()
        ->and($sources[0]->file)->toBe('horaires.txt')
        ->and($sources[0]->text)->toContain('du lundi au vendredi');
});

it('adds a folder with sub folders and skips unknown files', function () {
    $knowledge = (new KnowledgeBase)->addDirectory(docsPath());

    expect(array_keys($knowledge->files()))->toBe(['faq.md', 'horaires.txt', 'produits.json', 'sub/retours.md'])
        ->and(array_column(array_map(fn (Document $d) => ['s' => $d->source], $knowledge->documents()), 's'))
        ->toBe(['faq.md', 'horaires.txt', 'produits.json', 'sub/retours.md']);
});

// Keyword search: the right file is among the extracts sent
it('finds content from every file type', function (string $question, string $file) {
    $sources = (new KnowledgeBase)->add(docsPath())->search($question);

    expect(array_map(fn (Source $source) => $source->file, $sources))->toContain($file);
})->with([
    'markdown' => ['Livrez-vous en Suisse ?', 'faq.md'],
    'text' => ['Quel est le numéro de téléphone ?', 'horaires.txt'],
    'json' => ['Combien coûte le mocassin ?', 'produits.json'],
    'sub folder' => ['Comment retourner un article ?', 'sub/retours.md'],
]);

it('adds plain text', function () {
    $sources = (new KnowledgeBase)->addText('Le magasin ferme le dimanche.', 'horaires')->search('dimanche');

    expect($sources[0]->file)->toBe('horaires');
});

it('uses a custom label for a file', function () {
    $sources = (new KnowledgeBase)->addFile(docsPath('horaires.txt'), 'Service client')->search('téléphone');

    expect($sources[0]->file)->toBe('Service client');
});

it('re-indexes after a new file is added', function () {
    $knowledge = (new KnowledgeBase)->addFile(docsPath('faq.md'));
    expect($knowledge->search('téléphone'))->toBe([]);

    $knowledge->addFile(docsPath('horaires.txt'));

    expect($knowledge->search('téléphone'))->not->toBe([]);
});

it('throws for missing or unsupported files', function (string $method, string $path, string $message) {
    expect(fn () => (new KnowledgeBase)->{$method}($path))->toThrow(DocumentLoadException::class, $message);
})->with([
    'missing file' => ['addFile', '/no/such/file.md', 'does not exist'],
    'missing folder' => ['addDirectory', '/no/such/folder', 'does not exist'],
    'unsupported file' => ['addFile', docsPath('ignore.pdf'), 'No loader supports'],
    'missing path' => ['add', '/no/such/thing', 'does not exist'],
]);

it('uses custom loaders and retriever', function () {
    $retriever = new class implements RetrieverInterface
    {
        public array $indexed = [];

        public function index(array $chunks): void
        {
            $this->indexed = $chunks;
        }

        public function retrieve(string $query, int $limit): array
        {
            return [Source::fromChunk($this->indexed[0], 1.0)];
        }
    };

    $knowledge = new KnowledgeBase([new TextLoader(['pdf'])], retriever: $retriever);
    $knowledge->addFile(docsPath('ignore.pdf'));

    expect($knowledge->search('anything')[0]->file)->toBe('ignore.pdf')
        ->and($retriever->indexed[0])->toBeInstanceOf(Chunk::class);
});
