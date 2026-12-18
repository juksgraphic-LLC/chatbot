<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

use FilesystemIterator;
use Juksgraphic\ChatBot\Contracts\ChunkerInterface;
use Juksgraphic\ChatBot\Contracts\DocumentLoaderInterface;
use Juksgraphic\ChatBot\Contracts\IndexCacheInterface;
use Juksgraphic\ChatBot\Contracts\RetrieverInterface;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;
use Juksgraphic\ChatBot\Rag\Loaders\JsonLoader;
use Juksgraphic\ChatBot\Rag\Loaders\TextLoader;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * The bot's knowledge: files, chunks, search.
 *
 * Wires loaders, chunker and retriever together.
 * Files are read lazily, on the first search.
 */
final class KnowledgeBase
{
    /** @var array<string, string> Files to read: label => path. */
    private array $files = [];

    /** @var list<Document> Texts added directly. */
    private array $texts = [];

    /** Change it when chunk output changes. */
    public const int CACHE_VERSION = 1;

    /** @var list<Document>|null Loaded documents, null before reading. */
    private ?array $documents = null;

    /** @var list<Chunk> All chunks. */
    private array $chunks = [];

    /** True when the index matches the files. */
    private bool $indexed = false;

    /** @var list<DocumentLoaderInterface> Readers for each file type. */
    private array $loaders;

    /**
     * Create a knowledge base.
     *
     * @param  array<int, DocumentLoaderInterface>|null  $loaders  File readers, null for defaults.
     * @param  ChunkerInterface  $chunker  Cuts documents.
     * @param  RetrieverInterface  $retriever  Finds relevant chunks.
     * @param  IndexCacheInterface|null  $cache  Keeps chunks between requests.
     */
    public function __construct(
        ?array $loaders = null,
        /** Cuts documents. */
        private readonly ChunkerInterface $chunker = new ParagraphChunker,
        /** Finds relevant chunks. */
        private RetrieverInterface $retriever = new KeywordRetriever,
        /** Keeps chunks between requests. */
        private ?IndexCacheInterface $cache = null,
    ) {
        $this->loaders = array_values($loaders ?? [new TextLoader, new JsonLoader]);
    }

    /**
     * Add a file or a folder.
     *
     * @param  string  $path  File or folder path.
     * @return self
     *
     * @throws DocumentLoadException When missing or unsupported.
     */
    public function add(string $path): self
    {
        if (is_dir($path)) {
            return $this->addDirectory($path);
        }

        return $this->addFile($path);
    }

    /**
     * Add one file.
     *
     * @param  string  $path  File path.
     * @param  string|null  $label  Name shown in sources, file name by default.
     * @return self
     *
     * @throws DocumentLoadException When missing or unsupported.
     */
    public function addFile(string $path, ?string $label = null): self
    {
        if (! is_file($path)) {
            throw DocumentLoadException::notFound($path);
        }

        if ($this->loaderFor($path) === null) {
            throw DocumentLoadException::unsupported($path);
        }

        $this->files[$label ?? basename($path)] = $path;
        $this->indexed = false;
        $this->documents = null;

        return $this;
    }

    /**
     * Add every supported file of a folder.
     *
     * Sub-folders are read too. Other files are skipped.
     *
     * @param  string  $directory  Folder path.
     * @return self
     *
     * @throws DocumentLoadException When the folder is missing.
     */
    public function addDirectory(string $directory): self
    {
        if (! is_dir($directory)) {
            throw DocumentLoadException::notFound($directory);
        }

        $root = rtrim($directory, '/\\');
        $paths = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->isFile() && $this->loaderFor($file->getPathname()) !== null) {
                $paths[] = $file->getPathname();
            }
        }

        // Same order on every system
        sort($paths);

        foreach ($paths as $path) {
            // Label: path inside the folder, like "sub/faq.md"
            $label = str_replace('\\', '/', substr($path, strlen($root) + 1));
            $this->addFile($path, $label);
        }

        return $this;
    }

    /**
     * Add text directly, without a file.
     *
     * @param  string  $text  Knowledge text.
     * @param  string  $label  Name shown in sources.
     * @return self
     */
    public function addText(string $text, string $label = 'text'): self
    {
        $this->texts[] = new Document($label, $text);
        $this->indexed = false;
        $this->documents = null;

        return $this;
    }

    /**
     * Find the best chunks for a question.
     *
     * @param  string  $query  User question.
     * @param  int  $limit  Max results.
     * @return list<Source> Best first.
     *
     * @throws DocumentLoadException When a file cannot be read.
     */
    public function search(string $query, int $limit = 4): array
    {
        $this->index();

        return $this->retriever->retrieve($query, $limit);
    }

    /**
     * Read, cut and index everything now.
     *
     * Called by search(). Call it yourself to fail early.
     *
     * @return self
     *
     * @throws DocumentLoadException When a file cannot be read.
     */
    public function index(): self
    {
        if ($this->indexed) {
            return $this;
        }

        $key = $this->cache === null ? null : $this->fingerprint();
        $chunks = $key === null ? null : $this->cache?->get($key);

        if ($chunks === null) {
            $chunks = [];

            foreach ($this->documents() as $document) {
                array_push($chunks, ...$this->chunker->chunk($document));
            }

            if ($key !== null) {
                $this->cache?->set($key, $chunks);
            }
        }

        $this->chunks = $chunks;
        $this->retriever->index($this->chunks);
        $this->indexed = true;

        return $this;
    }

    /**
     * Keep chunks between requests (strategy).
     *
     * @param  IndexCacheInterface|null  $cache  Cache, null to stop caching.
     * @return self
     */
    public function useCache(?IndexCacheInterface $cache): self
    {
        $this->cache = $cache;
        $this->indexed = false;

        return $this;
    }

    /**
     * Build the cache key of the current content.
     *
     * Changes when a file changes (date, size),
     * a text changes, or a setting changes.
     *
     * @return string 64 hex characters.
     */
    public function fingerprint(): string
    {
        $files = [];

        foreach ($this->files as $label => $path) {
            clearstatcache(true, $path);
            $files[] = [(string) $label, $path, @filemtime($path), @filesize($path)];
        }

        $parts = [
            'version' => self::CACHE_VERSION,
            'chunker' => self::describe($this->chunker),
            'loaders' => array_map(self::describe(...), $this->loaders),
            'files' => $files,
            'texts' => array_map(fn (Document $text) => [$text->source, hash('sha256', $text->content)], $this->texts),
        ];

        return hash('sha256', (string) json_encode($parts));
    }

    /**
     * Read one more file type.
     *
     * Checked first, before the current loaders.
     *
     * @param  DocumentLoaderInterface  $loader  File reader.
     * @return self
     */
    public function addLoader(DocumentLoaderInterface $loader): self
    {
        array_unshift($this->loaders, $loader);
        $this->indexed = false;
        $this->documents = null;

        return $this;
    }

    /**
     * Replace the search strategy.
     *
     * The chunks are indexed again on the next search.
     *
     * @param  RetrieverInterface  $retriever  Keywords, embeddings or hybrid.
     * @return self
     */
    public function useRetriever(RetrieverInterface $retriever): self
    {
        $this->retriever = $retriever;
        $this->indexed = false;

        return $this;
    }

    /**
     * Get the search strategy.
     *
     * @return RetrieverInterface
     */
    public function retriever(): RetrieverInterface
    {
        return $this->retriever;
    }

    /**
     * Tell if nothing was added.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->files === [] && $this->texts === [];
    }

    /**
     * Get the added file paths.
     *
     * @return array<string, string> Label => path.
     */
    public function files(): array
    {
        return $this->files;
    }

    /**
     * Get all chunks (indexes first if needed).
     *
     * @return list<Chunk>
     *
     * @throws DocumentLoadException When a file cannot be read.
     */
    public function chunks(): array
    {
        return $this->index()->chunks;
    }

    /**
     * Read all documents, once per change.
     *
     * @return list<Document>
     *
     * @throws DocumentLoadException When a file cannot be read.
     */
    public function documents(): array
    {
        if ($this->documents !== null) {
            return $this->documents;
        }

        $documents = [];

        foreach ($this->files as $label => $path) {
            $document = $this->loaderFor($path)?->load($path) ?? throw DocumentLoadException::unsupported($path);
            $documents[] = new Document((string) $label, $document->content);
        }

        return $this->documents = [...$documents, ...$this->texts];
    }

    /**
     * Describe an object and its settings.
     *
     * @param  object  $part  Chunker or loader.
     * @return string Class and settings hash.
     */
    private static function describe(object $part): string
    {
        try {
            return $part::class.':'.hash('sha256', serialize($part));
        } catch (Throwable) {
            // Some objects cannot be serialized
            return $part::class;
        }
    }

    /**
     * Find the loader for a file.
     *
     * @param  string  $path  File path.
     * @return DocumentLoaderInterface|null
     */
    private function loaderFor(string $path): ?DocumentLoaderInterface
    {
        foreach ($this->loaders as $loader) {
            if ($loader->supports($path)) {
                return $loader;
            }
        }

        return null;
    }
}
