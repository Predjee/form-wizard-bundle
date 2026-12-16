<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Summary;

/**
 * Display text only, so it can live in the visitor's session and does not change when the form does.
 *
 * @internal
 */
final readonly class AnswerSummary
{
    /**
     * @param list<AnsweredStep> $steps
     */
    public function __construct(
        public array $steps,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->steps === [];
    }
}
