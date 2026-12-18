<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag;

/**
 * Turns text into search words.
 *
 * Lowercase, no accents, no stop words,
 * simple plural removal (French and English).
 */
final readonly class Tokenizer
{
    /** Accented letters and their plain form. */
    private const array ACCENTS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
        'œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss',
    ];

    /** Common French and English words to ignore. */
    private const array STOP_WORDS = [
        // French
        'a', 'au', 'aux', 'avec', 'ce', 'ces', 'cet', 'cette', 'dans', 'de', 'des', 'du', 'elle', 'en', 'est',
        'et', 'etre', 'eu', 'il', 'ils', 'je', 'la', 'le', 'les', 'leur', 'lui', 'ma', 'mais', 'me', 'mes',
        'moi', 'mon', 'ne', 'nos', 'notre', 'nous', 'on', 'ou', 'par', 'pas', 'pour', 'qu', 'que', 'qui',
        'sa', 'se', 'ses', 'son', 'sont', 'sur', 'ta', 'te', 'tes', 'toi', 'ton', 'tu', 'un', 'une', 'vos',
        'votre', 'vous', 'est-ce', 'quel', 'quelle', 'quels', 'quelles', 'comment', 'combien', 'y',
        // English
        'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'do', 'does', 'for', 'from', 'how', 'i', 'in',
        'is', 'it', 'its', 'me', 'my', 'of', 'on', 'or', 'our', 'so', 'than', 'that', 'the', 'their', 'them',
        'there', 'these', 'they', 'this', 'to', 'was', 'we', 'what', 'when', 'where', 'which', 'who', 'why',
        'will', 'with', 'you', 'your',
    ];

    /**
     * Split text into search words.
     *
     * @param  string  $text  Any text.
     * @return list<string> Words, duplicates kept.
     */
    public function tokenize(string $text): array
    {
        $text = strtr(mb_strtolower($text), self::ACCENTS);

        // Keep letters and digits only
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $tokens = [];

        foreach ($words as $word) {
            if (mb_strlen($word) < 2 || in_array($word, self::STOP_WORDS, true)) {
                continue;
            }

            $tokens[] = $this->singular($word);
        }

        return $tokens;
    }

    /**
     * Remove a simple plural ending.
     *
     * @param  string  $word  Lowercase word.
     * @return string
     */
    private function singular(string $word): string
    {
        // "chaussures" -> "chaussure", "prix" stays
        if (mb_strlen($word) > 3 && preg_match('/[^su]s$/u', $word) === 1) {
            return mb_substr($word, 0, -1);
        }

        if (mb_strlen($word) > 4 && str_ends_with($word, 'aux')) {
            return mb_substr($word, 0, -3).'al';
        }

        return $word;
    }
}
