<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Notification\LifecycleMailTypeInterface;

interface StatusMailerInterface
{
    /**
     * Sends the status mail to the customer; returns false when there is no customer address.
     */
    public function sendStatusMail(WizardSubmissionInterface $submission, LifecycleMailTypeInterface $type): bool;
}
