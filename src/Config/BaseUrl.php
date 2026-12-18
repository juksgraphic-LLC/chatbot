<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Config;

use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * Known OpenAI-compatible API base URLs.
 *
 * Every provider here uses the same format.
 */
enum BaseUrl: string
{
    /** Cerebras inference API. */
    case Cerebras = 'https://api.cerebras.ai/v1';

    /** OpenAI API. */
    case OpenAI = 'https://api.openai.com/v1';

    /** Mistral API (chat and embeddings). */
    case Mistral = 'https://api.mistral.ai/v1';

    /** Google Gemini, OpenAI-compatible endpoint. */
    case Gemini = 'https://generativelanguage.googleapis.com/v1beta/openai';

    /** Ollama on this computer, free and local. */
    case Ollama = 'http://localhost:11434/v1';

    /**
     * Turn an enum or string into a clean URL.
     *
     * @param  string|self  $url  Enum case or custom URL.
     * @return string URL without trailing slash.
     *
     * @throws ConfigurationException When the URL is invalid.
     */
    public static function resolve(string|self $url): string
    {
        if ($url instanceof self) {
            return $url->value;
        }

        // Remove spaces and trailing slashes
        $clean = rtrim(trim($url), '/');

        if ($clean === '') {
            throw ConfigurationException::emptyValue('baseUrl');
        }

        $scheme = parse_url($clean, PHP_URL_SCHEME);

        if (filter_var($clean, FILTER_VALIDATE_URL) === false || ! in_array($scheme, ['http', 'https'], true)) {
            throw ConfigurationException::invalidUrl($url);
        }

        return $clean;
    }
}
