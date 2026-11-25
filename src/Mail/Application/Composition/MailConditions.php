<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Composition;

use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Mails only see the fields a visitor could see, and conditional receivers and text blocks
 * are evaluated against that same data.
 *
 * @internal
 */
final readonly class MailConditions
{
    public function __construct(
        private ConditionEvaluatorInterface $conditionEvaluator,
    ) {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function visibleData(WizardFormInterface $wizard, WizardSubmissionInterface $submission): array
    {
        $data = $submission->getData();

        return $this->conditionEvaluator->visibleFields($wizard, $data)->filter($data);
    }

    /**
     * A stored rule that can no longer be read never matches, so nothing is sent or shown by accident.
     *
     * @param array<string, mixed>|null $conditions
     * @param array<string, array<string, mixed>> $visibleData
     */
    public function meets(?array $conditions, array $visibleData): bool
    {
        if ($conditions === null || ($conditions['rules'] ?? []) === []) {
            return true;
        }

        try {
            return $this->conditionEvaluator->isSatisfied(ConditionSet::fromArray($conditions), $visibleData);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
