<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Conversation;

use Juksgraphic\ChatBot\Exceptions\ConfigurationException;

/**
 * Builds the message list sent to the API.
 *
 * Order: system prompt, past exchanges, new question.
 */
final readonly class MessageBuilder
{
    /**
     * Create a builder.
     *
     * @param  int  $historyLimit  Past answers sent to the model.
     *
     * @throws ConfigurationException When the limit is negative.
     */
    public function __construct(
        /** Past answers sent to the model. */
        public int $historyLimit = 10,
    ) {
        if ($historyLimit < 0) {
            throw ConfigurationException::outOfRange('historyLimit', $historyLimit, 0, PHP_INT_MAX);
        }
    }

    /**
     * Build the messages for one question.
     *
     * @param  string  $question  New user question.
     * @param  Conversation  $history  Past answers.
     * @param  string|null  $systemPrompt  Instructions, null or empty for none.
     * @return list<array{role: string, content: string}> Messages in API format.
     */
    public function build(string $question, Conversation $history, ?string $systemPrompt = null): array
    {
        $messages = [];

        if ($systemPrompt !== null && trim($systemPrompt) !== '') {
            $messages[] = Message::system($systemPrompt);
        }

        array_push($messages, ...$history->messages($this->historyLimit));
        $messages[] = Message::user($question);

        return array_map(fn (Message $message) => $message->toArray(), $messages);
    }
}
