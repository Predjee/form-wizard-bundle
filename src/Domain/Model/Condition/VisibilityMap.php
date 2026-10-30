<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Model\Condition;

final readonly class VisibilityMap
{
    /**
     * @param array<string, array<string, bool>> $fields
     * @param array<string, bool> $steps
     */
    public function __construct(
        private array $fields,
        private array $steps = [],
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
                if ($this->fields[$stepUuid][$name] ?? false) {
                    $filtered[$stepUuid][$name] = $value;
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
