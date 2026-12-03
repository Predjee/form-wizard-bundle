<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Confirmation;

use Yiggle\FormWizardBundle\Mail\Application\Port\ConfirmationMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Sends whatever is still missing of a finished submission's admin mail and customer confirmation. Each mail has its
 * own claim in the sent-mail log, so a retry after a failure or a crashed worker never sends a mail twice.
 *
 * @internal
 */
final readonly class ConfirmationDelivery
{
    public const string ADMIN_TYPE = 'admin_notification';

    public const string CUSTOMER_TYPE = 'confirmation';

    /**
     * Every log type the delivery writes, for counting unconfirmed submissions.
     */
    public const array TYPES = [self::ADMIN_TYPE, self::CUSTOMER_TYPE];

    public function __construct(
        private SentMailLogInterface $log,
        private ConfirmationMailerInterface $mailer,
    ) {
    }

    /**
     * @return bool whether the customer confirmation was handled now, false when it was sent or claimed before
     */
    public function deliver(WizardSubmissionInterface $submission): bool
    {
        $this->once($submission, self::ADMIN_TYPE, $this->mailer->sendAdminMail(...));

        return $this->once($submission, self::CUSTOMER_TYPE, $this->mailer->sendCustomerConfirmation(...));
    }

    /**
     * @param \Closure(WizardSubmissionInterface): void $send
     */
    private function once(WizardSubmissionInterface $submission, string $type, \Closure $send): bool
    {
        if (! $this->log->claim($submission, $type)) {
            return false;
        }

        try {
            $send($submission);
        } catch (\Throwable $exception) {
            $this->log->release($submission, $type);
            throw $exception;
        }

        $this->log->markSent($submission, $type);

        return true;
    }
}
