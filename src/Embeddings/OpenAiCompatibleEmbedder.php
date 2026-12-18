<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Embeddings;

use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Contracts\EmbedderInterface;
use Juksgraphic\ChatBot\Contracts\HttpClientInterface;
use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\ConnectionException;

/**
 * Embedder for every "/embeddings" API.
 *
 * Works with OpenAI, Mistral, Ollama, Jina...
 * Cerebras has no embeddings API.
 */
final readonly class OpenAiCompatibleEmbedder implements EmbedderInterface
{
    /** Path added after the base URL. */
    public const string EMBED_PATH = '/embeddings';

    /** Clean base URL, without trailing slash. */
    public string $baseUrl;

    /**
     * Create the embedder.
     *
     * @param  string|BaseUrl  $baseUrl  Known provider or custom URL.
     * @param  HttpClientInterface  $client  Client with the embeddings API key.
     * @param  string  $model  Embedding model, like "text-embedding-3-small".
     * @param  int  $batchSize  Texts sent per request (1 to 2048).
     * @param  int|null  $dimensions  Shorter vectors, if the model allows it.
     *
     * @throws ConfigurationException When a setting is invalid.
     */
    public function __construct(
        string|BaseUrl $baseUrl,
        /** Client with the embeddings API key. */
        private HttpClientInterface $client,
        /** Embedding model name. */
        public string $model,
        /** Texts sent per request. */
        public int $batchSize = 64,
        /** Shorter vectors, if the model allows it. */
        public ?int $dimensions = null,
    ) {
        $this->baseUrl = BaseUrl::resolve($baseUrl);

        if (trim($model) === '') {
            throw ConfigurationException::emptyValue('model');
        }

        if ($batchSize < 1 || $batchSize > 2048) {
            throw ConfigurationException::outOfRange('batchSize', $batchSize, 1, 2048);
        }

        if ($dimensions !== null && $dimensions < 1) {
            throw ConfigurationException::outOfRange('dimensions', $dimensions, 1, PHP_INT_MAX);
        }
    }

    /**
     * Turn texts into vectors, in batches.
     *
     * @param  list<string>  $texts  Texts, not empty.
     * @return list<list<float>> One vector per text, same order.
     *
     * @throws ApiException When the API returns an error.
     * @throws ConnectionException When the API cannot be reached.
     */
    public function embed(array $texts): array
    {
        $vectors = [];

        foreach (array_chunk(array_values($texts), $this->batchSize) as $batch) {
            array_push($vectors, ...$this->request($batch));
        }

        return $vectors;
    }

    /**
     * Name the model and its size.
     *
     * @return string Like "text-embedding-3-small:256".
     */
    public function name(): string
    {
        return $this->dimensions === null ? $this->model : "{$this->model}:{$this->dimensions}";
    }

    /**
     * Send one batch to the API.
     *
     * @param  list<string>  $batch  Texts of this request.
     * @return list<list<float>>
     *
     * @throws ApiException When the API fails or replies badly.
     * @throws ConnectionException When the API cannot be reached.
     */
    private function request(array $batch): array
    {
        $body = ['model' => $this->model, 'input' => $batch];

        if ($this->dimensions !== null) {
            $body['dimensions'] = $this->dimensions;
        }

        $response = $this->client->post($this->baseUrl.self::EMBED_PATH, [], $body);

        if (! $response->isSuccess()) {
            $retryAfter = $response->header('retry-after');

            throw ApiException::fromStatus(
                $response->status,
                $response->body,
                is_numeric($retryAfter) ? (int) $retryAfter : null,
            );
        }

        $data = $response->json()['data'] ?? null;

        if (! is_array($data) || count($data) !== count($batch)) {
            throw ApiException::invalidResponse('expected '.count($batch).' embeddings in "data"', $response->status, $response->body);
        }

        // Keep the order of the texts
        usort($data, fn (mixed $a, mixed $b) => ((is_array($a) ? $a['index'] ?? 0 : 0) <=> (is_array($b) ? $b['index'] ?? 0 : 0)));

        return array_map(fn (mixed $item) => $this->readVector($item, $response->status, $response->body), $data);
    }

    /**
     * Read one "embedding" item.
     *
     * @param  mixed  $item  One element of "data".
     * @param  int  $status  HTTP status, for errors.
     * @param  string  $body  Raw body, for errors.
     * @return list<float>
     *
     * @throws ApiException When the vector is missing or wrong.
     */
    private function readVector(mixed $item, int $status, string $body): array
    {
        $vector = is_array($item) ? ($item['embedding'] ?? null) : null;

        if (! is_array($vector) || $vector === [] || array_filter($vector, fn (mixed $value) => ! is_int($value) && ! is_float($value)) !== []) {
            throw ApiException::invalidResponse('an embedding is not a list of numbers', $status, $body);
        }

        return array_map(floatval(...), array_values($vector));
    }
}
