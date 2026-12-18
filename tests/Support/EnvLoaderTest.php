<?php

use Juksgraphic\ChatBot\Tests\Support\EnvLoader;

/** Write a temporary .env file. */
function tempEnv(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($path, $content);

    return $path;
}

afterEach(function () {
    foreach (['TEST_ENV_A', 'TEST_ENV_B', 'TEST_ENV_C', 'TEST_ENV_EMPTY', 'TEST_ENV_KEEP'] as $name) {
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
    }
});

it('loads variables from a file', function () {
    $path = tempEnv(<<<'ENV'
        # comment
        TEST_ENV_A=plain

        TEST_ENV_B="double quoted"
        export TEST_ENV_C='single=quoted'
        not a variable line
        ENV);

    expect(EnvLoader::load($path))->toBe([
        'TEST_ENV_A' => 'plain',
        'TEST_ENV_B' => 'double quoted',
        'TEST_ENV_C' => 'single=quoted',
    ])->and(getenv('TEST_ENV_A'))->toBe('plain')
        ->and($_ENV['TEST_ENV_B'])->toBe('double quoted');
});

it('skips empty values', function () {
    EnvLoader::load(tempEnv("TEST_ENV_EMPTY=\n"));

    expect(getenv('TEST_ENV_EMPTY'))->toBeFalse();
});

it('never overrides the real environment', function () {
    putenv('TEST_ENV_KEEP=from-shell');

    EnvLoader::load(tempEnv('TEST_ENV_KEEP=from-file'));

    expect(getenv('TEST_ENV_KEEP'))->toBe('from-shell');
});

it('ignores a missing file', function () {
    expect(EnvLoader::load('/no/such/.env'))->toBe([]);
});
