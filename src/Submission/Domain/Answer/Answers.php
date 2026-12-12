<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Answer;

use Yiggle\Hive\Form\Domain\Definition\FormDefinition;

/**
 * The answers of a submission in the order of its questions; a question nobody answered has a null value.
 *
 * @api
 *
 * @implements \IteratorAggregate<int, Answer>
 */
final readonly class Answers implements \IteratorAggregate, \Countable
{
    /**
     * @param list<Answer> $answers
     */
    private function __construct(
        private array $answers,
    ) {
    }

    /**
     * @param array<string, mixed>  $data       answers by step uuid and field name, as stored
     * @param \Closure(string): bool $takesAnswer whether a field type takes answers; display-only fields are left out
     */
    public static function of(FormDefinition $definition, array $data, \Closure $takesAnswer): self
    {
        $answers = [];
        foreach ($definition->steps as $step) {
            $stepData = $data[$step->uuid] ?? [];
            foreach ($step->fields as $field) {
                if (! $takesAnswer($field->type)) {
                    continue;
                }
                $answers[] = new Answer($step->uuid, $field, \is_array($stepData) ? $stepData[$field->name] ?? null : null);
            }
        }

        return new self($answers);
    }

    /**
     * @return \ArrayIterator<int, Answer>
     */
    #[\Override]
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->answers);
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->answers);
    }
}
