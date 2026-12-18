<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Guard;

/**
 * Decision of a guard: allow or refuse.
 */
final readonly class GuardResult
{
    /** Reason: the question is too long. */
    public const string TOO_LONG = 'too_long';

    /** Reason: the question hits a forbidden topic. */
    public const string FORBIDDEN_TOPIC = 'forbidden_topic';

    /** Reason: strict mode and no document matches. */
    public const string NO_SOURCE = 'no_source';

    /** Reason: the classifier model found it off topic. */
    public const string OFF_TOPIC = 'off_topic';

    /** Reason: the model itself replied with the refusal. */
    public const string MODEL = 'model';

    /**
     * Create a result.
     *
     * @param  bool  $allowed  True when the question may go on.
     * @param  string|null  $reason  Refusal code, null when allowed.
     * @param  string  $detail  Human readable detail, for logs.
     */
    private function __construct(
        /** True when the question may go on. */
        public bool $allowed,
        /** Refusal code, null when allowed. */
        public ?string $reason = null,
        /** Human readable detail, for logs. */
        public string $detail = '',
    ) {}

    /**
     * Let the question go on.
     *
     * @return self
     */
    public static function allow(): self
    {
        return new self(true);
    }

    /**
     * Stop the question.
     *
     * @param  string  $reason  Refusal code, like "forbidden_topic".
     * @param  string  $detail  Human readable detail.
     * @return self
     */
    public static function refuse(string $reason, string $detail = ''): self
    {
        return new self(false, $reason, $detail);
    }

    /**
     * Tell if the question was refused.
     *
     * @return bool
     */
    public function isRefused(): bool
    {
        return ! $this->allowed;
    }
}
