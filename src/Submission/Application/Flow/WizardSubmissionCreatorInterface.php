<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Flow;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

interface WizardSubmissionCreatorInterface
{
    /**
     * `held` is true when the completion gate holds the submission (see CompletionGateInterface).
     *
     * @return array{
     *     submission: WizardSubmissionInterface,
     *     held: bool
     * }
     */
    public function create(
        WizardFormInterface $wizard,
        WizardFlowData $data,
        string $currency
    ): array;
}
