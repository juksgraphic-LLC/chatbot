<?php

use Juksgraphic\ChatBot\Embeddings\Vector;
use Juksgraphic\ChatBot\Exceptions\EmbeddingException;

it('normalizes to length 1', function () {
    expect(Vector::normalize([3, 4]))->toBe([0.6, 0.8])
        ->and(Vector::normalize([0, 0]))->toBe([0.0, 0.0]);
});

it('measures the cosine', function () {
    expect(Vector::cosine([1.0, 2.0], [2.0, 4.0]))->toEqualWithDelta(1.0, 1e-9)
        ->and(Vector::cosine([1.0, 0.0], [0.0, 3.0]))->toEqualWithDelta(0.0, 1e-9)
        ->and(Vector::cosine([1.0, 1.0], [-1.0, -1.0]))->toEqualWithDelta(-1.0, 1e-9)
        ->and(Vector::dot([0.6, 0.8], [0.6, 0.8]))->toEqualWithDelta(1.0, 1e-9);
});

it('refuses vectors of different sizes', function () {
    Vector::cosine([1.0, 0.0], [1.0]);
})->throws(EmbeddingException::class, 'different sizes: 2 and 1');

it('refuses an empty vector', function () {
    Vector::normalize([]);
})->throws(EmbeddingException::class);

it('packs and unpacks with float32 precision', function () {
    $vector = [0.123456789, -1.5, 0.0, 3.0e-5];
    $packed = Vector::pack($vector);

    expect(strlen($packed))->toBe(24)
        ->and(Vector::unpack($packed))->toEqualWithDelta($vector, 1e-6);
});

it('returns null for damaged packed text', function (string $packed) {
    expect(Vector::unpack($packed))->toBeNull();
})->with(['not base64' => ['@@@'], 'empty' => [''], 'wrong length' => [base64_encode('abc')]]);
