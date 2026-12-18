<?php

use Juksgraphic\ChatBot\Contracts\RetrieverInterface;
use Juksgraphic\ChatBot\Embeddings\EmbeddingRetriever;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\HybridRetriever;
use Juksgraphic\ChatBot\Rag\KeywordRetriever;
use Juksgraphic\ChatBot\Rag\Source;
use Juksgraphic\ChatBot\Tests\Support\FakeEmbedder;

/**
 * A retriever that returns fixed files, in order.
 *
 * @param  list<string>  $files  Files to return.
 */
function fixedRetriever(array $files): RetrieverInterface
{
    return new class($files) implements RetrieverInterface
    {
        /** @var list<Chunk> */
        public array $indexed = [];

        public function __construct(private array $files) {}

        public function index(array $chunks): void
        {
            $this->indexed = $chunks;
        }

        public function retrieve(string $query, int $limit): array
        {
            return array_map(fn (string $file) => new Source($file, 0, "Text of {$file}", 9.0), array_slice($this->files, 0, $limit));
        }
    };
}

it('mixes ranks with reciprocal rank fusion', function () {
    $hybrid = new HybridRetriever([fixedRetriever(['a', 'b', 'c']), fixedRetriever(['c', 'b'])]);

    $sources = $hybrid->retrieve('q', 4);

    // c: 1/63 + 1/61 = 0.032266 ; b: 2/62 = 0.032258 ; a: 1/61
    expect(array_map(fn (Source $source) => $source->file, $sources))->toBe(['c', 'b', 'a'])
        ->and($sources[0]->score)->toEqualWithDelta(1 / 63 + 1 / 61, 1e-12)
        ->and($sources[1]->score)->toEqualWithDelta(2 / 62, 1e-12)
        ->and($sources[0]->text)->toBe('Text of c');
});

it('respects the limit', function () {
    expect((new HybridRetriever([fixedRetriever(['a', 'b', 'c'])]))->retrieve('q', 2))->toHaveCount(2)
        ->and((new HybridRetriever([fixedRetriever(['a'])]))->retrieve('q', 0))->toBe([]);
});

it('indexes the chunks in every retriever', function () {
    $first = fixedRetriever([]);
    $second = fixedRetriever([]);
    $chunks = [new Chunk('a.md', 0, 'text')];

    (new HybridRetriever([$first, $second]))->index($chunks);

    expect($first->indexed)->toBe($chunks)
        ->and($second->indexed)->toBe($chunks);
});

it('finds exact names and synonyms together', function () {
    $hybrid = new HybridRetriever([new KeywordRetriever, new EmbeddingRetriever(new FakeEmbedder)]);
    $hybrid->index([
        new Chunk('faq.md', 0, 'La livraison prend 3 jours.'),
        new Chunk('produits.json', 0, 'Runner X : modèle léger.'),
    ]);

    $files = fn (string $query) => array_map(fn (Source $source) => $source->file, $hybrid->retrieve($query, 4));

    expect($files('Quand arrive mon colis ?'))->toBe(['faq.md'])
        ->and($files('Runner X'))->toBe(['produits.json']);
});

it('checks its settings', function (Closure $build) {
    $build();
})->throws(ConfigurationException::class)->with([
    'no retriever' => [fn () => new HybridRetriever([])],
    'k 0' => [fn () => new HybridRetriever([new KeywordRetriever], 0)],
]);
