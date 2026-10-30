<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Domain\Model\Condition\VisibilityMap;

interface ConditionEvaluatorInterface
{
    /**
     * @param array<string, array<string, mixed>> $answers
     */
    public function isSatisfied(ConditionSet $conditions, array $answers): bool;

    /**
     * @param array<string, array<string, mixed>> $submittedData
     */
    public function visibleFields(WizardFormInterface $wizard, array $submittedData): VisibilityMap;

    /**
     * Visibility of the fields in one repeatable group row; rules may use `ConditionFieldReference::CURRENT_ROW`.
     *
     * @param array<mixed> $rowFields the group's `rowFields` config
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $answers visible answers outside the row
     * @return array<string, bool>
     */
    public function visibleRowFields(array $rowFields, array $row, array $answers): array;

    /**
     * Option values of a choice field whose own rule is not met.
     *
     * @param array<string, mixed> $config
     * @param array<string, array<string, mixed>> $answers
     * @return list<string>
     */
    public function hiddenOptionValues(array $config, array $answers): array;
}
