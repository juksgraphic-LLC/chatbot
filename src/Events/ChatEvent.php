<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Events;

use Juksgraphic\ChatBot\Conversation\Answer;
use Juksgraphic\ChatBot\Guard\GuardResult;
use Juksgraphic\ChatBot\Rag\Source;
use Throwable;

/**
 * What a listener receives.
 *
 * Fields not used by an event stay null.
 */
final readonly class ChatEvent
{
    /**
     * Create an event.
     *
     * @param  Event  $event  Which moment.
     * @param  string  $question  Clean user question.
     * @param  string  $conversationId  Current conversation id.
     * @param  float  $durationMs  Time since the question arrived.
     * @param  list<Source>|null  $sources  Found extracts (Searched, Answered).
     * @param  Answer|null  $answer  The answer (Refused, Answered).
     * @param  GuardResult|null  $guard  Guard decision; null for model refusals.
     * @param  Throwable|null  $error  The error (Failed).
     */
    public function __construct(
        /** Which moment. */
        public Event $event,
        /** Clean user question. */
        public string $question,
        /** Current conversation id. */
        public string $conversationId,
        /** Time since the question arrived. */
        public float $durationMs = 0.0,
        /** @var list<Source>|null Found extracts. */
        public ?array $sources = null,
        /** The answer. */
        public ?Answer $answer = null,
        /** Guard decision. */
        public ?GuardResult $guard = null,
        /** The error. */
        public ?Throwable $error = null,
    ) {}
}
