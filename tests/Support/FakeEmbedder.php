<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Tests\Support;

use Juksgraphic\ChatBot\Contracts\EmbedderInterface;

/**
 * Embedder for tests: one dimension per word family.
 *
 * "colis" and "livraison" share a dimension,
 * so it finds synonyms like a real model.
 * Counts calls to check the vector cache.
 */
final class FakeEmbedder implements EmbedderInterface
{
    /** Word starts for each dimension. */
    public const array FAMILIES = [
        ['livr', 'expédi', 'envoi', 'envoy', 'colis', 'recevoir', 'reçoi'],
        ['retour', 'retourn', 'rembours', 'échang'],
        ['prix', 'coût', 'coût', 'tarif', 'combien', 'cher'],
        ['basket', 'chaussure', 'sneaker', 'running', 'mocassin', 'botte'],
        ['paiement', 'payer', 'carte', 'paypal'],
    ];

    /** @var list<list<string>> Texts of each embed() call. */
    public array $calls = [];

    /**
     * Create the fake.
     *
     * @param  string  $model  Name used in cache keys.
     */
    public function __construct(private string $model = 'fake-embed') {}

    /**
     * Count word families in each text.
     *
     * @param  list<string>  $texts  Texts to embed.
     * @return list<list<float>>
     */
    public function embed(array $texts): array
    {
        $this->calls[] = $texts;

        return array_map($this->vector(...), $texts);
    }

    /**
     * Name the fake model.
     *
     * @return string
     */
    public function name(): string
    {
        return $this->model;
    }

    /**
     * Count texts sent, all calls together.
     *
     * @return int
     */
    public function textsSent(): int
    {
        return array_sum(array_map(count(...), $this->calls));
    }

    /**
     * Build the vector of one text.
     *
     * @param  string  $text  Text to embed.
     * @return list<float>
     */
    private function vector(string $text): array
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $vector = array_fill(0, count(self::FAMILIES), 0.0);

        foreach ($words as $word) {
            foreach (self::FAMILIES as $dimension => $starts) {
                foreach ($starts as $start) {
                    if (str_starts_with($word, $start)) {
                        $vector[$dimension]++;

                        continue 3;
                    }
                }
            }
        }

        return $vector;
    }
}
