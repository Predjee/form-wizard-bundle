<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Report;

/**
 * A field with fixed choices whose answers are counted in a report.
 *
 * @internal
 */
final readonly class ReportField
{
    /**
     * @param list<array{value: string, label: string}> $options
     */
    public function __construct(
        public string $key,
        public string $step,
        public string $field,
        public ?string $group,
        public string $label,
        public string $groupLabel,
        public array $options,
    ) {
    }

    public function groupKey(): string
    {
        return $this->step . '::' . $this->group;
    }
}
