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
}
