<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Config;

use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * Model name and generation settings.
 *
 * Immutable: each "with" method returns a copy.
 */
final readonly class ModelOptions
{
    /** Most stop words the API accepts. */
    public const int MAX_STOP_WORDS = 4;

    /** @var list<string> Words that stop the generation. */
    public array $stop;

    /**
     * Create model options.
     *
     * @param  string  $model  Model id, like "llama-3.3-70b".
     * @param  float  $temperature  Randomness, from 0 to 2.
     * @param  int  $maxTokens  Longest answer, in tokens.
     * @param  float|null  $topP  Nucleus sampling, from 0 to 1.
     * @param  array<int, string>  $stop  Words that stop the generation.
     * @param  int|null  $seed  Seed for repeatable answers.
     *
     * @throws ConfigurationException When a value is invalid.
     */
    public function __construct(
        /** Model id, like "llama-3.3-70b". */
        public string $model,
        /** Randomness, from 0 to 2. */
        public float $temperature = 0.3,
        /** Longest answer, in tokens. */
        public int $maxTokens = 1024,
        /** Nucleus sampling, from 0 to 1. */
        public ?float $topP = null,
        array $stop = [],
        /** Seed for repeatable answers. */
        public ?int $seed = null,
    ) {
        if (trim($model) === '') {
            throw ConfigurationException::emptyValue('model');
        }

        if ($temperature < 0 || $temperature > 2) {
            throw ConfigurationException::outOfRange('temperature', $temperature, 0, 2);
        }

        if ($maxTokens < 1) {
            throw ConfigurationException::outOfRange('maxTokens', $maxTokens, 1, PHP_INT_MAX);
        }

        if ($topP !== null && ($topP < 0 || $topP > 1)) {
            throw ConfigurationException::outOfRange('topP', $topP, 0, 1);
        }

        if (count($stop) > self::MAX_STOP_WORDS) {
            throw ConfigurationException::tooMany('stop', self::MAX_STOP_WORDS);
        }

        $this->stop = array_values($stop);
    }

    /**
     * Build options from an array.
     *
     * @param  array{model?: string, temperature?: float, maxTokens?: int, topP?: float|null, stop?: array<int, string>, seed?: int|null}  $data  Option values.
     * @return self
     *
     * @throws ConfigurationException When a value is invalid.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            model: $data['model'] ?? '',
            temperature: (float) ($data['temperature'] ?? 0.3),
            maxTokens: (int) ($data['maxTokens'] ?? 1024),
            topP: isset($data['topP']) ? (float) $data['topP'] : null,
            stop: $data['stop'] ?? [],
            seed: isset($data['seed']) ? (int) $data['seed'] : null,
        );
    }

    /**
     * Return a copy with another model.
     *
     * @param  string  $model  New model id.
     * @return self
     *
     * @throws ConfigurationException When the model is empty.
     */
    public function withModel(string $model): self
    {
        return new self($model, $this->temperature, $this->maxTokens, $this->topP, $this->stop, $this->seed);
    }

    /**
     * Return a copy with another temperature.
     *
     * @param  float  $temperature  New value, from 0 to 2.
     * @return self
     *
     * @throws ConfigurationException When out of range.
     */
    public function withTemperature(float $temperature): self
    {
        return new self($this->model, $temperature, $this->maxTokens, $this->topP, $this->stop, $this->seed);
    }

    /**
     * Return a copy with another token limit.
     *
     * @param  int  $maxTokens  New limit, at least 1.
     * @return self
     *
     * @throws ConfigurationException When below 1.
     */
    public function withMaxTokens(int $maxTokens): self
    {
        return new self($this->model, $this->temperature, $maxTokens, $this->topP, $this->stop, $this->seed);
    }

    /**
     * Export settings in the API request format.
     *
     * Empty optional values are left out.
     *
     * @return array<string, mixed> Fields for the request body.
     */
    public function toRequest(): array
    {
        $body = [
            'model' => $this->model,
            'temperature' => $this->temperature,
            'max_completion_tokens' => $this->maxTokens,
        ];

        if ($this->topP !== null) {
            $body['top_p'] = $this->topP;
        }

        if ($this->stop !== []) {
            $body['stop'] = $this->stop;
        }

        if ($this->seed !== null) {
            $body['seed'] = $this->seed;
        }

        return $body;
    }

    /**
     * Export the options as an array.
     *
     * @return array{model: string, temperature: float, maxTokens: int, topP: float|null, stop: list<string>, seed: int|null}
     */
    public function toArray(): array
    {
        return [
            'model' => $this->model,
            'temperature' => $this->temperature,
            'maxTokens' => $this->maxTokens,
            'topP' => $this->topP,
            'stop' => $this->stop,
            'seed' => $this->seed,
        ];
    }
}
