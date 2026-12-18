<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * PSR-3 logger for tests: keeps every log.
 */
final class ArrayLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> Logs, in order. */
    public array $logs = [];

    /**
     * Keep one log.
     *
     * @param  mixed  $level  PSR-3 level.
     * @param  string|Stringable  $message  Log text.
     * @param  array<string, mixed>  $context  Extra data.
     * @return void
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->logs[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }

    /**
     * Get "level: message" lines.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        return array_map(fn (array $log) => "{$log['level']}: {$log['message']}", $this->logs);
    }
}
