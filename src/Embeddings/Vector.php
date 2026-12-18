<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Embeddings;

use Juksgraphic\ChatBot\Exceptions\EmbeddingException;

/**
 * Small math and storage helpers for vectors.
 */
final class Vector
{
    /**
     * Scale a vector to length 1.
     *
     * @param  array<int, float|int>  $vector  Vector to scale.
     * @return list<float> Same direction, length 1.
     *
     * @throws EmbeddingException When the vector is empty.
     */
    public static function normalize(array $vector): array
    {
        if ($vector === []) {
            throw EmbeddingException::emptyVector();
        }

        $values = array_map(floatval(...), array_values($vector));
        $length = sqrt(array_sum(array_map(fn (float $value) => $value * $value, $values)));

        // A zero vector stays as it is
        if ($length == 0.0) {
            return $values;
        }

        return array_map(fn (float $value) => $value / $length, $values);
    }

    /**
     * Measure how close two vectors are.
     *
     * @param  array<int, float>  $a  First vector.
     * @param  array<int, float>  $b  Second vector.
     * @return float Cosine, from -1 to 1 (1 = same meaning).
     *
     * @throws EmbeddingException When sizes differ or a vector is empty.
     */
    public static function cosine(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            throw EmbeddingException::dimensionMismatch(count($a), count($b));
        }

        $a = self::normalize($a);
        $b = self::normalize($b);

        return self::dot($a, $b);
    }

    /**
     * Multiply two vectors of the same size.
     *
     * Equals the cosine for normalized vectors.
     *
     * @param  list<float>  $a  First vector.
     * @param  list<float>  $b  Second vector.
     * @return float
     *
     * @throws EmbeddingException When sizes differ.
     */
    public static function dot(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            throw EmbeddingException::dimensionMismatch(count($a), count($b));
        }

        $sum = 0.0;

        foreach ($a as $index => $value) {
            $sum += $value * $b[$index];
        }

        return $sum;
    }

    /**
     * Pack a vector into short text.
     *
     * 32-bit floats in base64: about 4x smaller than JSON.
     *
     * @param  array<int, float|int>  $vector  Vector to pack.
     * @return string Base64 text.
     */
    public static function pack(array $vector): string
    {
        return base64_encode(pack('g*', ...array_map(floatval(...), array_values($vector))));
    }

    /**
     * Unpack text made by pack().
     *
     * @param  string  $packed  Base64 text.
     * @return list<float>|null Null when the text is damaged.
     */
    public static function unpack(string $packed): ?array
    {
        $bytes = base64_decode($packed, true);

        if ($bytes === false || $bytes === '' || strlen($bytes) % 4 !== 0) {
            return null;
        }

        $values = unpack('g*', $bytes);

        return $values === false ? null : array_values($values);
    }
}
