<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Confirmation;

use Yiggle\FormWizardBundle\Mail\Application\MessageHandler\SendConfirmationMailsHandler;
use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SubmissionMailerInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Sends the confirmation of a finished submission again on request of an admin, right away.
 * Never sent before (queued or failed): all mails go out now and are logged, so the queue will not send them again.
 * Sent before: only the customer gets it again; the organisation already has it.
 *
 * @internal
 */
final readonly class ConfirmationResender
{
    public function __construct(
        private SentMailLogInterface $log,
        private SubmissionMailerInterface $mailer,
        private CustomerMailerInterface $customerMailer,
    ) {
    }

    public function resend(WizardSubmissionInterface $submission): ConfirmationResult
    {
        if ($submission->getStatus() !== SubmissionStatus::Completed) {
            return ConfirmationResult::NotFinished;
        }

        if ($this->log->claim($submission, SendConfirmationMailsHandler::TYPE)) {
            try {
                $this->mailer->sendSubmissionMails($submission->getForm(), $submission);
            } catch (\Throwable $exception) {
                $this->log->release($submission, SendConfirmationMailsHandler::TYPE);
                throw $exception;
            }

            return ConfirmationResult::SentAll;
        }

        return $this->customerMailer->sendCustomerMail($submission) ? ConfirmationResult::SentToCustomer : ConfirmationResult::NoCustomerAddress;
    }
}
