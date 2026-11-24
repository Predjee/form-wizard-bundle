<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

interface NotificationDispatcherInterface
{
    public function dispatchNotifications(
        WizardFormInterface $wizard,
        WizardSubmissionInterface $submission,
    ): void;
}
