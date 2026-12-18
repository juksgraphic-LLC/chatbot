<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Config;

use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * Who the bot is and how it talks.
 *
 * Immutable: each "with" method returns a copy.
 */
final readonly class Persona
{
    /**
     * Create a persona.
     *
     * @param  string  $name  Name the bot uses for itself.
     * @param  string  $behavior  Instructions on tone and style.
     * @param  string|null  $language  Answer language, like "fr".
     *
     * @throws ConfigurationException When the name is empty.
     */
    public function __construct(
        /** Name the bot uses for itself. */
        public string $name,
        /** Instructions on tone and style. */
        public string $behavior = '',
        /** Answer language, null means auto. */
        public ?string $language = null,
    ) {
        if (trim($name) === '') {
            throw ConfigurationException::emptyValue('name');
        }
    }

    /**
     * Build a persona from an array.
     *
     * @param  array{name?: string, behavior?: string, language?: string|null}  $data  Persona values.
     * @return self
     *
     * @throws ConfigurationException When the name is missing.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'] ?? '',
            behavior: $data['behavior'] ?? '',
            language: $data['language'] ?? null,
        );
    }

    /**
     * Return a copy with another name.
     *
     * @param  string  $name  New bot name.
     * @return self
     *
     * @throws ConfigurationException When the name is empty.
     */
    public function withName(string $name): self
    {
        return new self($name, $this->behavior, $this->language);
    }

    /**
     * Return a copy with another behavior.
     *
     * @param  string  $behavior  New instructions.
     * @return self
     */
    public function withBehavior(string $behavior): self
    {
        return new self($this->name, $behavior, $this->language);
    }

    /**
     * Return a copy with another language.
     *
     * @param  string|null  $language  New language, null for auto.
     * @return self
     */
    public function withLanguage(?string $language): self
    {
        return new self($this->name, $this->behavior, $language);
    }

    /**
     * Export the persona as an array.
     *
     * @return array{name: string, behavior: string, language: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'behavior' => $this->behavior,
            'language' => $this->language,
        ];
    }
}
