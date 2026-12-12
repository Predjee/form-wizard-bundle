<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Yiggle\Hive\Form\Domain\Definition\FieldDefinition;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;

/**
 * The questions an export has columns for: every question of the definitions the exported submissions were answered
 * against, once per step field. A question takes its label and place from the newest definition that has it; questions
 * only older definitions have follow at the end, so a removed question keeps its column for those who answered it.
 *
 * @internal
 */
final readonly class ExportQuestions
{
    /**
     * @param list<array{string, FieldDefinition}> $questions step uuid and question, in column order
     */
    private function __construct(
        private array $questions,
    ) {
    }

    /**
     * @param list<FormDefinition> $definitions newest first
     * @param \Closure(string): bool $takesAnswer whether a field type takes answers; display-only fields have no column
     */
    public static function of(array $definitions, \Closure $takesAnswer): self
    {
        $questions = [];
        foreach ($definitions as $definition) {
            foreach ($definition->steps as $step) {
                foreach ($step->fields as $field) {
                    if (! isset($questions[$field->uuid]) && $takesAnswer($field->type)) {
                        $questions[$field->uuid] = [$step->uuid, $field];
                    }
                }
            }
        }

        return new self(array_values($questions));
    }

    /**
     * @return list<array{string, FieldDefinition}> step uuid and question, in column order
     */
    public function all(): array
    {
        return $this->questions;
    }
}
