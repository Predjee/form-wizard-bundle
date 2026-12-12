<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Summary;

/**
 * One question with the answer as the visitor gave it, ready to show; a repeatable group carries one list of
 * questions per entry instead of an answer.
 *
 * @internal
 */
final readonly class AnsweredQuestion
{
    /**
     * @param list<list<self>> $entries
     */
    private function __construct(
        public string $label,
        public string $answer,
        public array $entries,
    ) {
    }

    public static function answer(string $label, string $answer): self
    {
        return new self($label, $answer, []);
    }

    /**
     * @param list<list<self>> $entries
     */
    public static function group(string $label, array $entries): self
    {
        return new self($label, '', $entries);
    }

    public function isGroup(): bool
    {
        return $this->entries !== [];
    }
}
