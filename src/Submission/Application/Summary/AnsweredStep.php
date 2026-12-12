<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Summary;

/**
 * A step of the form with the questions the visitor answered on it.
 *
 * @internal
 */
final readonly class AnsweredStep
{
    /**
     * @param non-empty-list<AnsweredQuestion> $questions
     */
    public function __construct(
        public string $title,
        public array $questions,
    ) {
    }
}
