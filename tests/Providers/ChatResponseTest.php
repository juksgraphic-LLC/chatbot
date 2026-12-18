<?php

use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Providers\ChatResponse;
use Juksgraphic\ChatBot\Providers\Usage;

it('builds a response from API data', function () {
    $data = [
        'model' => 'gpt-4o-mini',
        'choices' => [['message' => ['content' => 'Yes'], 'finish_reason' => 'length']],
        'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 1, 'total_tokens' => 6],
    ];

    $response = ChatResponse::fromApi($data);

    expect($response->content)->toBe('Yes')
        ->and($response->isTruncated())->toBeTrue()
        ->and($response->usage->totalTokens)->toBe(6)
        ->and($response->raw)->toBe($data);
});

it('accepts a null content and a missing usage', function () {
    $response = ChatResponse::fromApi(['choices' => [['message' => ['content' => null]]]]);

    expect($response->content)->toBe('')
        ->and($response->isTruncated())->toBeFalse()
        ->and($response->usage->toArray())->toBe(['promptTokens' => 0, 'completionTokens' => 0, 'totalTokens' => 0]);
});

it('throws without choices', function () {
    ChatResponse::fromApi(['choices' => []]);
})->throws(ApiException::class);

it('computes the total when the API omits it', function () {
    expect(Usage::fromApi(['prompt_tokens' => 4, 'completion_tokens' => 6])->totalTokens)->toBe(10);
});
