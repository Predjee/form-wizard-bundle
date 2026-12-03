<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Confirmation;

use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Sends the confirmation of a finished submission again on request of an admin, right away.
 * Mails never sent (queued, failed or lost): they go out now and are logged, so the queue will not send them again.
 * Confirmation sent before: only the customer gets it again; the organisation already has its mail.
 *
 * @internal
 */
final readonly class ConfirmationResender
{
    public function __construct(
        private ConfirmationDelivery $delivery,
        private CustomerMailerInterface $customerMailer,
    ) {
    }

    public function resend(WizardSubmissionInterface $submission): ConfirmationResult
    {
        if ($submission->getStatus() !== SubmissionStatus::Completed) {
            return ConfirmationResult::NotFinished;
        }

        if ($this->delivery->deliver($submission)) {
            return ConfirmationResult::SentAll;
        }

        return $this->customerMailer->sendCustomerMail($submission) ? ConfirmationResult::SentToCustomer : ConfirmationResult::NoCustomerAddress;
    }
}
