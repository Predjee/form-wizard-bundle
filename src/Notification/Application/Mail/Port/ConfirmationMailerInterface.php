<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Sends the two mails of a finished submission one by one, so each can be logged on its own. Both follow the form's
 * mail settings and send nothing when the form disables the mail or has no recipient for it.
 *
 * @internal
 */
interface ConfirmationMailerInterface
{
    public function sendAdminMail(WizardSubmissionInterface $submission): void;

    public function sendCustomerConfirmation(WizardSubmissionInterface $submission): void;
}
