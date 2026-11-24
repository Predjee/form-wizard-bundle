<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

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
