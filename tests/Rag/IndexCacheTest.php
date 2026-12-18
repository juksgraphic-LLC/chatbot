<?php

use Juksgraphic\ChatBot\Contracts\DocumentLoaderInterface;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use Juksgraphic\ChatBot\Rag\Chunk;
use Juksgraphic\ChatBot\Rag\Document;
use Juksgraphic\ChatBot\Rag\FileIndexCache;
use Juksgraphic\ChatBot\Rag\InMemoryIndexCache;
use Juksgraphic\ChatBot\Rag\KnowledgeBase;
use Juksgraphic\ChatBot\Rag\Loaders\TextLoader;
use Juksgraphic\ChatBot\Rag\ParagraphChunker;

/** A new empty temp folder. */
function tempCacheDir(): string
{
    $dir = sys_get_temp_dir().'/chatbot-cache-'.bin2hex(random_bytes(6));
    mkdir($dir);
    register_shutdown_function(function () use ($dir) {
        array_map(unlink(...), glob($dir.'/*') ?: []);
        @rmdir($dir);
    });

    return $dir;
}

/** A loader that counts the files it reads. */
function countingLoader(): DocumentLoaderInterface
{
    return new class implements DocumentLoaderInterface
    {
        public int $reads = 0;

        public function supports(string $path): bool
        {
            return (new TextLoader)->supports($path);
        }

        public function load(string $path): Document
        {
            $this->reads++;

            return (new TextLoader)->load($path);
        }
    };
}

// ---------- FileIndexCache ----------

it('writes and reads chunks on disk', function () {
    $cache = new FileIndexCache(tempCacheDir());
    $chunks = [new Chunk('faq.md', 0, 'Délai : 3 jours'), new Chunk('faq.md', 1, 'Prix')];

    $cache->set('abc', $chunks);

    expect($cache->get('abc'))->toEqual($chunks)
        ->and($cache->get('other'))->toBeNull();
});

it('treats a damaged file as missing', function () {
    $dir = tempCacheDir();
    file_put_contents($dir.'/chunks-abc.json', '[{"source":"a"}]');

    expect((new FileIndexCache($dir))->get('abc'))->toBeNull();
});

it('clears its files only', function () {
    $dir = tempCacheDir();
    file_put_contents($dir.'/keep.txt', 'x');
    $cache = new FileIndexCache($dir);
    $cache->set('a', []);
    $cache->set('b', []);

    $cache->clear();

    expect(array_map(basename(...), glob($dir.'/*')))->toBe(['keep.txt']);
});

it('refuses a missing folder', function () {
    new FileIndexCache('/no/such/folder');
})->throws(StorageException::class);

// ---------- KnowledgeBase with a cache ----------

it('reads files once, then uses the cache', function () {
    $cache = new InMemoryIndexCache;
    $first = countingLoader();
    (new KnowledgeBase([$first], cache: $cache))->add(__DIR__.'/../Fixtures/docs/faq.md')->search('livraison');

    // Next request: same files, new objects
    $second = countingLoader();
    $sources = (new KnowledgeBase([$second], cache: $cache))->add(__DIR__.'/../Fixtures/docs/faq.md')->search('livraison');

    expect($first->reads)->toBe(1)
        ->and($second->reads)->toBe(0)
        ->and($cache->hits)->toBe(1)
        ->and($sources[0]->file)->toBe('faq.md');
});

it('reads again when a file changes', function () {
    $dir = tempCacheDir();
    file_put_contents($dir.'/info.txt', 'La livraison prend 3 jours.');
    $cache = new FileIndexCache($dir);

    $before = (new KnowledgeBase(cache: $cache))->add($dir.'/info.txt')->fingerprint();
    file_put_contents($dir.'/info.txt', 'La livraison prend 10 jours, plus long.');
    $base = (new KnowledgeBase(cache: $cache))->add($dir.'/info.txt');

    expect($base->fingerprint())->not->toBe($before)
        ->and($base->search('livraison')[0]->text)->toContain('10 jours');
});

it('changes the key with texts or settings', function () {
    $key = fn (KnowledgeBase $base) => $base->fingerprint();

    $base = (new KnowledgeBase)->addText('A', 'a');

    expect($key((new KnowledgeBase)->addText('A', 'a')))->toBe($key($base))
        ->and($key((new KnowledgeBase)->addText('B', 'a')))->not->toBe($key($base))
        ->and($key((new KnowledgeBase(chunker: new ParagraphChunker(500)))->addText('A', 'a')))->not->toBe($key($base));
});

it('still gives documents with a cache hit', function () {
    $cache = new InMemoryIndexCache;
    (new KnowledgeBase(cache: $cache))->addText('Texte', 'note')->index();

    $base = (new KnowledgeBase(cache: $cache))->addText('Texte', 'note');

    expect($base->chunks())->toHaveCount(1)
        ->and($base->documents()[0]->content)->toBe('Texte');
});

it('can stop caching', function () {
    $cache = new InMemoryIndexCache;
    $base = (new KnowledgeBase(cache: $cache))->addText('Texte', 'note');
    $base->useCache(null)->index();

    expect($cache->get($base->fingerprint()))->toBeNull();
});
