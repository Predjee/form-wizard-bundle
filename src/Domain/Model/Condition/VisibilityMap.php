<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Model\Condition;

final readonly class VisibilityMap
{
    /**
     * @param array<string, array<string, bool>> $fields
     */
    public function __construct(
        private array $fields
    ) {
    }

    public function isVisible(string $stepUuid, string $fieldName): bool
    {
        return $this->fields[$stepUuid][$fieldName] ?? false;
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public function toArray(): array
    {
        return $this->fields;
    }
}
