<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Answer;

use Yiggle\Hive\Form\Domain\Definition\FieldDefinition;

/**
 * What a person answered to one question, together with the question as they saw it.
 *
 * @api
 */
final readonly class Answer
{
    public function __construct(
        public string $stepUuid,
        public FieldDefinition $field,
        public mixed $value,
    ) {
    }

    public function isGiven(): bool
    {
        return $this->value !== null && $this->value !== '' && $this->value !== [];
    }
}
