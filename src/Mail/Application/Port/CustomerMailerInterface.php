<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 */
interface CustomerMailerInterface
{
    /**
     * The address the confirmation goes to, or null when the form has no (valid) customer address.
     */
    public function customerAddress(WizardSubmissionInterface $submission): ?string;

    /**
     * Sends the confirmation to the customer; returns false when there is no customer address or mail.
     */
    public function sendCustomerMail(WizardSubmissionInterface $submission): bool;
}
