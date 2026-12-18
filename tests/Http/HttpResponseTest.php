<?php

use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Http\HttpResponse;

it('detects success statuses', function (int $status, bool $success) {
    expect((new HttpResponse($status))->isSuccess())->toBe($success);
})->with([
    [200, true],
    [204, true],
    [199, false],
    [301, false],
    [404, false],
    [500, false],
]);

it('reads headers without caring about case', function () {
    $response = new HttpResponse(200, '', ['Retry-After' => '5']);

    expect($response->header('retry-after'))->toBe('5')
        ->and($response->header('RETRY-AFTER'))->toBe('5')
        ->and($response->header('missing'))->toBeNull();
});

it('decodes a JSON body', function () {
    expect((new HttpResponse(200, '{"a":1}'))->json())->toBe(['a' => 1]);
});

it('throws when the body is not JSON', function () {
    (new HttpResponse(502, '<html>Bad gateway</html>'))->json();
})->throws(ApiException::class, 'body is not a JSON object');
