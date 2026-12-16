<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Confirmation;

use Yiggle\Hive\Notification\Application\Mail\Port\CustomerMailerInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * Unsent mails go out now and are logged, so the queue will not send them again. After an earlier send only the
 * customer gets it again.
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

    public function resend(SubmissionInterface $submission): ConfirmationResult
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
