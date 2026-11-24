<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Yiggle\FormWizardBundle\Application\Contract\CompletionGateInterface;
use Yiggle\FormWizardBundle\Application\Data\CompletionStatus;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

/**
 * Core default: every submission completes directly.
 */
final readonly class DirectCompletionGate implements CompletionGateInterface
{
    public function holds(WizardFormInterface $wizard, WizardSubmissionInterface $submission): bool
    {
        return false;
    }

    public function start(WizardFormInterface $wizard, WizardSubmissionInterface $submission): ?string
    {
        throw new \LogicException('DirectCompletionGate never holds a submission.');
    }

    /**
     * Only reached for a submission held before the holding module was switched off; nothing resolves it here.
     */
    public function status(WizardSubmissionInterface $submission): CompletionStatus
    {
        return CompletionStatus::Pending;
    }
}
