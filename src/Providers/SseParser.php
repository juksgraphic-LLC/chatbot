<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Providers;

/**
 * Cuts a Server-Sent Events stream into messages.
 *
 * Bytes arrive in random pieces: an event
 * may be split across two pieces.
 */
final class SseParser
{
    /** Bytes not yet ended by a blank line. */
    private string $buffer = '';

    /**
     * Add bytes and get the finished events.
     *
     * @param  string  $bytes  New piece of the stream.
     * @return list<string> Data of each finished event.
     */
    public function feed(string $bytes): array
    {
        $this->buffer .= str_replace(["\r\n", "\r"], "\n", $bytes);
        $events = [];

        while (($end = strpos($this->buffer, "\n\n")) !== false) {
            $block = substr($this->buffer, 0, $end);
            $this->buffer = substr($this->buffer, $end + 2);

            $data = $this->data($block);

            if ($data !== null) {
                $events[] = $data;
            }
        }

        return $events;
    }

    /**
     * Get the last event without a blank line.
     *
     * @return list<string>
     */
    public function finish(): array
    {
        $data = $this->data($this->buffer);
        $this->buffer = '';

        return $data === null ? [] : [$data];
    }

    /**
     * Read the "data:" lines of one event.
     *
     * @param  string  $block  Lines of one event.
     * @return string|null Joined data, null when none.
     */
    private function data(string $block): ?string
    {
        $lines = [];

        foreach (explode("\n", $block) as $line) {
            if (str_starts_with($line, 'data:')) {
                $lines[] = ltrim(substr($line, 5), ' ');
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }
}
