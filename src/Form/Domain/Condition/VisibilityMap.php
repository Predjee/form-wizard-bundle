<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Condition;

/**
 * @api
 */
final readonly class VisibilityMap
{
    /**
     * @param array<string, array<string, bool>> $fields
     * @param array<string, bool> $steps
     * @param array<string, array<string, mixed>> $answers visible answers without hidden row fields or options
     */
    public function __construct(
        private array $fields,
        private array $steps = [],
        private array $answers = [],
    ) {
    }

    public function isStepVisible(string $stepUuid): bool
    {
        return $this->steps[$stepUuid] ?? false;
    }

    public function isVisible(string $stepUuid, string $fieldName): bool
    {
        return $this->fields[$stepUuid][$fieldName] ?? false;
    }

    /**
     * @param array<string, array<string, mixed>> $data
     * @return array<string, array<string, mixed>>
     */
    public function filter(array $data): array
    {
        $filtered = [];
        foreach ($data as $stepUuid => $fields) {
            if (! \is_array($fields) || ! array_key_exists($stepUuid, $this->fields)) {
                continue;
            }
            $filtered[$stepUuid] = [];
            foreach ($fields as $name => $value) {
                // System values ("fw:" keys, such as the discount) are not fields and have no rules.
                if (str_starts_with((string) $name, 'fw:')) {
                    $filtered[$stepUuid][$name] = $value;
                } elseif ($this->fields[$stepUuid][$name] ?? false) {
                    $filtered[$stepUuid][$name] = \array_key_exists($name, $this->answers[$stepUuid] ?? []) ? $this->answers[$stepUuid][$name] : $value;
                }
            }
        }

        return $filtered;
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public function toArray(): array
    {
        return $this->fields;
    }
}
