<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Events;

use Juksgraphic\ChatBot\Exceptions\ApiException;
use Juksgraphic\ChatBot\Rag\Source;
use Psr\Log\LoggerInterface;

/**
 * Writes chat events to a PSR-3 logger.
 *
 * Questions and answers are not logged by
 * default: they may hold personal data.
 */
final readonly class LogListener
{
    /** Start of every log message. */
    public const string PREFIX = 'ChatBot: ';

    /**
     * Create a log listener.
     *
     * @param  LoggerInterface  $logger  Any PSR-3 logger (Monolog, Laravel...).
     * @param  bool  $logContent  Also log question and answer texts.
     */
    public function __construct(
        /** Any PSR-3 logger. */
        private LoggerInterface $logger,
        /** Also log question and answer texts. */
        public bool $logContent = false,
    ) {}

    /**
     * Log one event at the right level.
     *
     * @param  ChatEvent  $event  Event to log.
     * @return void
     */
    public function __invoke(ChatEvent $event): void
    {
        $context = $this->baseContext($event);

        match ($event->event) {
            Event::Asking => $this->logger->debug(self::PREFIX.'question received', $context),
            Event::Searched => $this->logger->debug(self::PREFIX.'documents searched', [...$context, ...$this->searchContext($event->sources ?? [])]),
            Event::Refused => $this->logger->notice(self::PREFIX.'question refused', [
                ...$context,
                'reason' => $event->answer?->refusalReason,
                'detail' => $event->guard?->detail ?? '',
            ]),
            Event::Answered => $this->logAnswer($event, $context),
            Event::Failed => $this->logger->error(self::PREFIX.'question failed', [
                ...$context,
                'error' => $event->error === null ? null : $event->error::class,
                'message' => $event->error?->getMessage(),
                'status' => $event->error instanceof ApiException ? $event->error->statusCode : null,
            ]),
        };
    }

    /**
     * Log an answer, skipping refusals.
     *
     * Refusals are already logged by Refused.
     *
     * @param  ChatEvent  $event  Answered event.
     * @param  array<string, mixed>  $context  Base context.
     * @return void
     */
    private function logAnswer(ChatEvent $event, array $context): void
    {
        $answer = $event->answer;

        if ($answer === null || $answer->isRefused()) {
            return;
        }

        $context = [
            ...$context,
            'model' => $answer->model,
            'prompt_tokens' => $answer->usage->promptTokens,
            'completion_tokens' => $answer->usage->completionTokens,
            'total_tokens' => $answer->usage->totalTokens,
            'sources' => count($answer->sources),
        ];

        if ($this->logContent) {
            $context['answer'] = $answer->content;
        }

        // A cut answer needs attention
        $answer->truncated
            ? $this->logger->warning(self::PREFIX.'answer truncated, raise maxTokens', $context)
            : $this->logger->info(self::PREFIX.'answer sent', $context);
    }

    /**
     * Build the fields shared by all logs.
     *
     * @param  ChatEvent  $event  Event to describe.
     * @return array<string, mixed>
     */
    private function baseContext(ChatEvent $event): array
    {
        $context = [
            'conversation' => $event->conversationId,
            'duration_ms' => round($event->durationMs, 1),
            'question_length' => mb_strlen($event->question),
        ];

        if ($this->logContent) {
            $context['question'] = $event->question;
        }

        return $context;
    }

    /**
     * Describe found extracts.
     *
     * @param  list<Source>  $sources  Found extracts.
     * @return array<string, mixed>
     */
    private function searchContext(array $sources): array
    {
        return [
            'sources' => count($sources),
            'files' => array_values(array_unique(array_map(fn (Source $source) => $source->file, $sources))),
            'best_score' => $sources === [] ? null : round($sources[0]->score, 4),
        ];
    }
}
