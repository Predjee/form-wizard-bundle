<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 */
interface StatusMailerInterface
{
    /**
     * Sends the status mail to the customer; returns false when there is no customer address.
     */
    public function sendStatusMail(WizardSubmissionInterface $submission, LifecycleMailTypeInterface $type): bool;
}
