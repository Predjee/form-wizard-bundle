<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

interface NotificationDispatcherInterface
{
    public function dispatchNotifications(
        WizardFormInterface $wizard,
        WizardSubmissionInterface $submission,
    ): void;
}
