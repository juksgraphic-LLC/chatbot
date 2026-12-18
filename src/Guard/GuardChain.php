<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Guard;

use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Contracts\GuardInterface;

/**
 * Runs several guards in order.
 *
 * The first refusal wins.
 */
final readonly class GuardChain implements GuardInterface
{
    /** @var list<GuardInterface> Guards, in order. */
    public array $guards;

    /**
     * Create a chain.
     *
     * @param  array<int, GuardInterface>  $guards  Guards, in order.
     */
    public function __construct(array $guards = [])
    {
        $this->guards = array_values($guards);
    }

    /**
     * Build the default chain.
     *
     * Length (4000), forbidden topics, no source.
     *
     * @return self
     */
    public static function defaults(): self
    {
        return new self([new QuestionLengthGuard, new ForbiddenTopicsGuard, new NoSourceGuard]);
    }

    /**
     * Return a copy with one more guard.
     *
     * @param  GuardInterface  $guard  Guard added at the end.
     * @return self
     */
    public function with(GuardInterface $guard): self
    {
        return new self([...$this->guards, $guard]);
    }

    /**
     * Run each guard until one refuses.
     *
     * @param  string  $question  User question.
     * @param  Scope  $scope  Topics and strict mode.
     * @param  array<int, mixed>|null  $sources  Found extracts.
     * @return GuardResult
     */
    public function check(string $question, Scope $scope, ?array $sources): GuardResult
    {
        foreach ($this->guards as $guard) {
            $result = $guard->check($question, $scope, $sources);

            if ($result->isRefused()) {
                return $result;
            }
        }

        return GuardResult::allow();
    }
}
